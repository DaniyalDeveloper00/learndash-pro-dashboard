<?php
/**
 * Frontend - data layer (LearnDash queries: progress, groups, users, quizzes).
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit; // Exit if accessed directly.
}

/**
 * Returns the LearnDash activity table name if it exists, otherwise an empty string. Checked before running raw SQL.
 */
function lddash_tbl(){
    global $wpdb; $t=$wpdb->prefix.'learndash_user_activity';
    return $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$t))===$t ? $t : '';
}

/**
 * Returns the timestamp of the user's last LearnDash activity.
 */
function lddash_last_active($uid){
    global $wpdb; $t=lddash_tbl(); if(!$t) return 0;
    return (int)$wpdb->get_var($wpdb->prepare("SELECT MAX(activity_updated) FROM $t WHERE user_id=%d",$uid));
}

/**
 * Returns a user's progress in one course: percentage, steps done and total steps (cached per request).
 */
function lddash_progress($uid,$cid){
    static $c=[]; $k=$uid.'_'.$cid; if(isset($c[$k])) return $c[$k];
    $r=['pct'=>0,'done'=>0,'total'=>0];
    if(function_exists('learndash_course_progress')){
        $p=learndash_course_progress(['user_id'=>$uid,'course_id'=>$cid,'array'=>true]);
        if(is_array($p)){ $r['pct']=(int)round($p['percentage']??0); $r['done']=(int)($p['completed']??0); $r['total']=(int)($p['total']??0); }
    }
    return $c[$k]=$r;
}

/**
 * Returns the IDs of all users enrolled in a course (cached for 5 minutes in a transient).
 */
function lddash_course_user_ids($cid){
    $k='lddash_cu_'.$cid; $c=get_transient($k); if(is_array($c)) return $c;
    $ids=[];
    if(function_exists('learndash_get_users_for_course')){
        $q=learndash_get_users_for_course($cid,['fields'=>'ID'],true);
        if(is_object($q)&&method_exists($q,'get_results')) $ids=array_map('intval',(array)$q->get_results());
        elseif(is_array($q)) $ids=array_map('intval',$q);
    }
    set_transient($k,$ids,300); return $ids;
}

/**
 * Returns course posts for the given post statuses, sorted by title.
 */
function lddash_courses($statuses=['publish']){ return get_posts(['post_type'=>'sfwd-courses','post_status'=>$statuses,'numberposts'=>-1,'orderby'=>'title','order'=>'ASC']); }

/**
 * Returns the IDs of all published LearnDash groups.
 */
function lddash_all_groups(){ return array_map('intval',get_posts(['post_type'=>'groups','post_status'=>'publish','numberposts'=>-1,'fields'=>'ids','orderby'=>'title','order'=>'ASC'])); }

/**
 * Returns the group IDs the current user can manage (all groups for admin, own groups for a leader).
 */
function lddash_leader_groups(){
    if(lddash_is_admin()) return lddash_all_groups();
    return function_exists('learndash_get_administrators_group_ids') ? array_map('intval',(array)learndash_get_administrators_group_ids(get_current_user_id())) : [];
}

/**
 * Returns the user IDs of all members of a group.
 */
function lddash_group_users($gid){ return function_exists('learndash_get_groups_user_ids') ? array_map('intval',(array)learndash_get_groups_user_ids($gid)) : []; }

/**
 * Returns the course IDs assigned to a group.
 */
function lddash_group_courses($gid){ return function_exists('learndash_group_enrolled_courses') ? array_map('intval',(array)learndash_group_enrolled_courses($gid)) : []; }

/**
 * Returns the user IDs of the leaders of a group.
 */
function lddash_group_leader_ids($gid){ return function_exists('learndash_get_groups_administrator_ids') ? array_map('intval',(array)learndash_get_groups_administrator_ids($gid)) : []; }

/**
 * Permission check: can the current user manage this learner? (admin = always, leader = only members of own groups).
 */
function lddash_can_manage_user($uid){
    if(lddash_is_admin()) return true;
    if(!lddash_is_leader()) return false;
    foreach(lddash_leader_groups() as $g){ if(in_array((int)$uid,lddash_group_users($g),true)) return true; }
    return false;
}

/**
 * Returns all learner IDs inside the current leader's groups. Used to limit what a leader can see.
 */
function lddash_scope_ids(){
    $ids=[]; foreach(lddash_leader_groups() as $g) $ids=array_merge($ids,lddash_group_users($g));
    return array_values(array_unique($ids));
}

/**
 * Returns a user's enrolled courses with progress, completion, certificate link, thumbnail and URL.
 */
function lddash_user_courses($uid){
    static $c=[]; if(isset($c[$uid])) return $c[$uid];
    $out=[];
    foreach((array)learndash_user_get_enrolled_courses($uid) as $cid){
        $cid=(int)$cid; if(get_post_status($cid)!=='publish') continue;
        $p=lddash_progress($uid,$cid);
        $cd=function_exists('learndash_user_get_course_completed_date')?(int)learndash_user_get_course_completed_date($uid,$cid):0;
        $fin=($cd>0||$p['pct']>=100);
        $out[]=['id'=>$cid,'title'=>get_the_title($cid),'pct'=>$fin?100:$p['pct'],'done'=>$p['done'],'total'=>$p['total'],'fin'=>$fin,'cd'=>$cd,
            'cert'=>function_exists('learndash_get_course_certificate_link')?learndash_get_course_certificate_link($cid,$uid):'',
            'thumb'=>get_the_post_thumbnail_url($cid,'medium'),'url'=>get_permalink($cid)];
    }
    return $c[$uid]=$out;
}

/**
 * IDs of every course a user has completed, enrolled or not (LearnDash keeps progress when access ends).
 * Read from the "course_completed_{id}" user meta and the "_sfwd-course_progress" record.
 */
function lddash_user_completed_course_ids($uid){
    $uid=(int)$uid; $ids=[]; if($uid<1) return $ids;
    foreach((array)get_user_meta($uid) as $k=>$v){
        if(preg_match('/^course_completed_(\d+)$/',(string)$k,$m) && (int)(is_array($v)?reset($v):$v)>0) $ids[]=(int)$m[1];
    }
    $prog=get_user_meta($uid,'_sfwd-course_progress',true);
    if(is_array($prog)){ foreach($prog as $cid=>$p){ if(is_array($p)&&(int)($p['total']??0)>0&&(int)($p['completed']??0)>=(int)$p['total']) $ids[]=(int)$cid; } }
    return array_values(array_unique(array_filter($ids)));
}

/**
 * Returns a user's quiz attempts (newest first) from user meta.
 */
function lddash_user_quizzes($uid){
    $a=get_user_meta($uid,'_sfwd-quizzes',true); $a=is_array($a)?$a:[];
    usort($a,function($x,$y){ return (int)($y['time']??0)<=>(int)($x['time']??0); });
    return $a;
}

/**
 * Builds the numbers shown on a learner's stat boxes (courses, completed, average progress, quizzes, certificates).
 */
function lddash_user_summary($uid){
    $cs=lddash_user_courses($uid); $d=0; $s=0; $ce=0;
    foreach($cs as $c){ if($c['fin']) $d++; $s+=$c['pct']; if($c['cert']) $ce++; }
    $q=lddash_user_quizzes($uid); $pq=0; foreach($q as $a){ if(!empty($a['pass'])) $pq++; }
    return ['courses'=>count($cs),'done'=>$d,'prog'=>count($cs)-$d,'avg'=>$cs?(int)round($s/count($cs)):0,'quizzes'=>count($q),'passed'=>$pq,'certs'=>$ce];
}

/**
 * Collects everything about one group: courses, members with progress, average progress and leaders.
 */
function lddash_group_data($gid){
    static $c=[]; if(isset($c[$gid])) return $c[$gid];
    $courses=lddash_group_courses($gid); $mem=[]; $sum=0;
    foreach(lddash_group_users($gid) as $m){
        $u=get_userdata($m); if(!$u) continue;
        $s=0; $d=0; foreach($courses as $cid){ $p=lddash_progress($m,$cid); $s+=$p['pct']; if($p['pct']>=100) $d++; }
        $avg=$courses?(int)round($s/count($courses)):0; $sum+=$avg;
        $mem[]=['id'=>$m,'name'=>$u->display_name,'email'=>$u->user_email,'avg'=>$avg,'done'=>$d,'last'=>lddash_last_active($m)];
    }
    return $c[$gid]=['id'=>$gid,'title'=>get_the_title($gid),'courses'=>$courses,'members'=>$mem,'avg'=>$mem?(int)round($sum/count($mem)):0,'leaders'=>lddash_group_leader_ids($gid)];
}

/**
 * Reads quiz attempts straight from the LearnDash activity table. Optionally limited to certain user IDs.
 */
function lddash_quiz_rows($limit=50,$uids=null){
    global $wpdb; $t=lddash_tbl(); if(!$t) return [];
    $m=$wpdb->prefix.'learndash_user_activity_meta'; $w="a.activity_type='quiz'";
    if(is_array($uids)){ if(!$uids) return []; $w.=' AND a.user_id IN ('.implode(',',array_map('intval',$uids)).')'; }
    $wpdb->suppress_errors(true);
    $r=$wpdb->get_results("SELECT a.user_id,a.post_id,a.course_id,a.activity_status,a.activity_completed,a.activity_updated,
        (SELECT activity_meta_value FROM $m WHERE activity_id=a.activity_id AND activity_meta_key='percentage' LIMIT 1) pct,
        (SELECT activity_meta_value FROM $m WHERE activity_id=a.activity_id AND activity_meta_key='score' LIMIT 1) score,
        (SELECT activity_meta_value FROM $m WHERE activity_id=a.activity_id AND activity_meta_key='count' LIMIT 1) cnt,
        (SELECT activity_meta_value FROM $m WHERE activity_id=a.activity_id AND activity_meta_key='statistic_ref_id' LIMIT 1) ref
        FROM $t a WHERE $w ORDER BY a.activity_updated DESC LIMIT ".(int)$limit);
    $wpdb->suppress_errors(false);
    return (array)$r;
}

