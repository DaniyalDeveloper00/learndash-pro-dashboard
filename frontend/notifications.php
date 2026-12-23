<?php
/**
 * Frontend - notifications: DB table, LearnDash event hooks, bell dropdown, notifications page and "send notification" form.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit; // Exit if accessed directly.
}

/**
 * Returns the notifications table name.
 */
function lddash_nt(){ global $wpdb; return $wpdb->prefix.'lddash_notifications'; }

/**
 * Creates the notifications table once (runs again only when the DB version changes).
 */
add_action('init',function(){
    if(get_option('lddash_db_ver')==='2.6') return;
    global $wpdb; require_once ABSPATH.'wp-admin/includes/upgrade.php';
    $cc=$wpdb->get_charset_collate(); $t=lddash_nt();
    dbDelta("CREATE TABLE $t (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  user_id bigint(20) unsigned NOT NULL,
  type varchar(40) NOT NULL DEFAULT 'info',
  title varchar(190) NOT NULL DEFAULT '',
  message text NULL,
  url varchar(255) NOT NULL DEFAULT '',
  is_read tinyint(1) NOT NULL DEFAULT 0,
  created int(10) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY  (id),
  KEY user_read (user_id,is_read),
  KEY created (created)
) $cc;");
    update_option('lddash_db_ver','2.6');
},5);

/**
 * Stores one notification for one user. Returns the new ID (0 on failure).
 */
function lddash_notify($uid,$title,$msg='',$type='info',$url=''){
    $uid=(int)$uid; $title=trim(wp_strip_all_tags((string)$title)); if(!$uid||$title==='') return 0;
    global $wpdb; $wpdb->suppress_errors(true);
    $ok=$wpdb->insert(lddash_nt(),['user_id'=>$uid,'type'=>sanitize_key($type),'title'=>wp_html_excerpt($title,190),'message'=>wp_kses_post($msg),'url'=>esc_url_raw($url),'is_read'=>0,'created'=>time()]);
    $wpdb->suppress_errors(false);
    return $ok?(int)$wpdb->insert_id:0;
}

/**
 * Sends the same notification to many users (duplicates removed).
 */
function lddash_notify_many($uids,$title,$msg='',$type='info',$url=''){
    foreach(array_unique(array_filter(array_map('intval',(array)$uids))) as $u) lddash_notify($u,$title,$msg,$type,$url);
}

/**
 * Number of unread notifications of a user.
 */
function lddash_notif_unread($uid){
    global $wpdb; $t=lddash_nt(); $wpdb->suppress_errors(true);
    $n=(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $t WHERE user_id=%d AND is_read=0",$uid));
    $wpdb->suppress_errors(false); return $n;
}

/**
 * Latest notifications of a user (newest first).
 */
function lddash_notif_items($uid,$limit=15,$offset=0){
    global $wpdb; $t=lddash_nt(); $wpdb->suppress_errors(true);
    $r=$wpdb->get_results($wpdb->prepare("SELECT * FROM $t WHERE user_id=%d ORDER BY id DESC LIMIT %d OFFSET %d",$uid,$limit,$offset));
    $wpdb->suppress_errors(false); return (array)$r;
}

/**
 * Renders one notification row (used in the bell dropdown and on the notifications page).
 */
function lddash_notif_row($n,$compact=false){
    $ic=['course'=>'book','done'=>'check','quiz'=>'file','assign'=>'clipboard','group'=>'layers','member'=>'star','alert'=>'alert'][$n->type]??'bell';
    $un=!(int)$n->is_read;
    $act='';
    if($n->url) $act.='<a class="ld-ib" href="'.esc_url($n->url).'" title="' . esc_attr__('Open', 'ld-pro-dashboard') . '">'.lddash_icon('link',15).'</a>';
    if($un) $act.='<button type="button" class="ld-ib" data-do="notif_read" data-id="'.(int)$n->id.'" title="' . esc_attr__('Mark as read', 'ld-pro-dashboard') . '">'.lddash_icon('check',15).'</button>';
    $act.='<button type="button" class="ld-ib" data-do="notif_del" data-id="'.(int)$n->id.'" title="' . esc_attr__('Delete', 'ld-pro-dashboard') . '">'.lddash_icon('trash',15).'</button>';
    return '<div class="ld-nt'.($un?' unread':'').($compact?' sm':'').'" data-status="'.($un?'unread':'read').'"><span class="ld-nti">'.lddash_icon($ic,18).'</span><div class="ld-ntb"><strong>'.esc_html($n->title).'</strong>'.($n->message?'<p>'.wp_kses_post($n->message).'</p>':'').'<small>'.esc_html(sprintf(__('%s ago', 'ld-pro-dashboard'),human_time_diff((int)$n->created,time()))).'</small></div><div class="ld-nta">'.$act.'</div></div>';
}

/**
 * Bell button + dropdown placeholder for the top bar.
 */
function lddash_bell_html($uid){
    $n=lddash_notif_unread($uid);
    return '<div class="ld-bellw"><button type="button" class="ld-bell" data-bell="1" aria-label="'.esc_attr__('Notifications', 'ld-pro-dashboard').'">'.lddash_icon('bell',20).'<span class="ld-badge" '.($n?'':'style="display:none"').'>'.($n>99?'99+':$n).'</span></button>'
        .'<div class="ld-bellbox"><div class="ld-bellh"><strong>' . esc_html__('Notifications', 'ld-pro-dashboard') . '</strong><button type="button" class="ld-btn sm ghost" data-do="notif_readall">' . esc_html__('Mark all read', 'ld-pro-dashboard') . '</button></div><div class="ld-bellb"></div><div class="ld-bellf"><button type="button" class="ld-btn sm" data-nav="notifications">' . esc_html__('View all', 'ld-pro-dashboard') . '</button></div></div></div>';
}

/** Users who lead any group the given learner belongs to. */
function lddash_leaders_of_user($uid){
    $o=[]; if(function_exists('learndash_get_users_group_ids')){ foreach((array)learndash_get_users_group_ids($uid) as $g) $o=array_merge($o,lddash_group_leader_ids($g)); }
    return array_values(array_unique(array_map('intval',$o)));
}

/** Administrator IDs (max 20) for site-wide alerts. */
function lddash_admin_ids(){ return array_map('intval',get_users(['role'=>'administrator','fields'=>'ID','number'=>20])); }

/* ---------- automatic notifications from LearnDash events ---------- */
add_action('learndash_update_course_access',function($uid,$cid,$list=null,$remove=false){
    if($remove) return;
    lddash_notify($uid,__('You were enrolled in a course', 'ld-pro-dashboard'),get_the_title($cid),'course',get_permalink($cid));
},10,4);

add_action('learndash_course_completed',function($d){
    $u=$d['user']??null; $c=$d['course']??null; if(!$u||!$c) return;
    $uid=is_object($u)?(int)$u->ID:(int)$u; $cid=is_object($c)?(int)$c->ID:(int)$c; $name=lddash_uname($uid);
    lddash_notify($uid,__('Course completed 🎉', 'ld-pro-dashboard'),get_the_title($cid),'done',get_permalink($cid));
    lddash_notify_many(lddash_leaders_of_user($uid),sprintf(__('%s completed a course', 'ld-pro-dashboard'),$name),get_the_title($cid),'done');
},10,1);

add_action('learndash_quiz_completed',function($data,$user=null){
    $q=$data['quiz']??0; $qid=is_object($q)?(int)$q->ID:(int)$q; $uid=is_object($user)?(int)$user->ID:get_current_user_id(); if(!$uid||!$qid) return;
    $pass=!empty($data['pass']); $pct=round((float)($data['percentage']??0));
    lddash_notify($uid,$pass?sprintf(__('Quiz passed (%d%%)', 'ld-pro-dashboard'),$pct):sprintf(__('Quiz not passed (%d%%)', 'ld-pro-dashboard'),$pct),get_the_title($qid),'quiz');
},10,2);

add_action('learndash_assignment_uploaded',function($aid,$meta=null){
    $p=get_post($aid); if(!$p) return; $name=lddash_uname($p->post_author);
    lddash_notify_many(array_merge(lddash_leaders_of_user($p->post_author),lddash_admin_ids()),sprintf(__('New assignment from %s', 'ld-pro-dashboard'),$name),get_the_title($aid),'assign');
},10,2);

add_action('learndash_assignment_approved',function($aid){
    $p=get_post($aid); if($p) lddash_notify($p->post_author,__('Your assignment was approved', 'ld-pro-dashboard'),get_the_title($aid),'assign');
},10,1);

add_action('learndash_new_essay_submitted',function($eid,$args=null){
    $p=get_post($eid); if(!$p) return;
    lddash_notify_many(array_merge(lddash_leaders_of_user($p->post_author),lddash_admin_ids()),sprintf(__('New essay from %s', 'ld-pro-dashboard'),lddash_uname($p->post_author)),get_the_title($eid),'assign');
},10,2);

add_action('ld_added_group_access',function($uid,$gid){ lddash_notify($uid,__('You were added to a group', 'ld-pro-dashboard'),get_the_title($gid),'group'); },10,2);
add_action('ld_added_leader_group_access',function($uid,$gid){ lddash_notify($uid,__('You are now a leader of a group', 'ld-pro-dashboard'),get_the_title($gid),'group'); },10,2);

/* ---------- AJAX actions ---------- */
add_filter('lddash_student_actions',function($a){ return array_merge($a,['notif_recent','notif_count','notif_read','notif_del','notif_readall']); });
add_filter('lddash_ajax_actions',function($a){
    $a['notif_recent']=function($x){
        $uid=get_current_user_id(); $h=''; foreach(lddash_notif_items($uid,8) as $r) $h.=lddash_notif_row($r,true);
        wp_send_json_success(['html'=>$h?:('<div class="ld-empty">' . esc_html__('No notifications yet.', 'ld-pro-dashboard') . '</div>'),'count'=>lddash_notif_unread($uid)]);
    };
    $a['notif_count']=function($x){ wp_send_json_success(['count'=>lddash_notif_unread(get_current_user_id())]); };
    $a['notif_read']=function($x){
        global $wpdb; $wpdb->update(lddash_nt(),['is_read'=>1],['id'=>absint($_POST['id']??0),'user_id'=>get_current_user_id()]);
        wp_send_json_success(['count'=>lddash_notif_unread(get_current_user_id())]);
    };
    $a['notif_readall']=function($x){
        global $wpdb; $wpdb->update(lddash_nt(),['is_read'=>1],['user_id'=>get_current_user_id(),'is_read'=>0]);
        wp_send_json_success(['count'=>0,'msg'=>__('All marked as read', 'ld-pro-dashboard')]);
    };
    $a['notif_del']=function($x){
        global $wpdb; $wpdb->delete(lddash_nt(),['id'=>absint($_POST['id']??0),'user_id'=>get_current_user_id()]);
        wp_send_json_success(['count'=>lddash_notif_unread(get_current_user_id())]);
    };
    $a['notif_send']=function($x){
        if(!$x['priv']) wp_send_json_error(__('Permission denied.', 'ld-pro-dashboard'));
        $title=sanitize_text_field($_POST['title']??''); $msg=sanitize_textarea_field($_POST['message']??''); $url=esc_url_raw($_POST['url']??''); $aud=sanitize_text_field($_POST['aud']??'');
        if($title==='') wp_send_json_error(__('Title is required.', 'ld-pro-dashboard'));
        $ids=[];
        if(in_array($aud,['all','leaders','learners'],true)){
            if(!$x['admin']) wp_send_json_error(__('Permission denied.', 'ld-pro-dashboard'));
            $q=['fields'=>'ID','number'=>5000];
            if($aud==='leaders') $q['role']='group_leader'; elseif($aud==='learners') $q['role__not_in']=['administrator','group_leader'];
            $ids=get_users($q);
        } elseif(preg_match('/^g(\d+)$/',$aud,$mm)){
            $g=(int)$mm[1]; if(!in_array($g,lddash_leader_groups(),true)) wp_send_json_error(__('Permission denied.', 'ld-pro-dashboard'));
            $ids=lddash_group_users($g);
        } else wp_send_json_error(__('Please choose who should receive it.', 'ld-pro-dashboard'));
        $ids=array_values(array_unique(array_map('intval',$ids)));
        if(!$ids) wp_send_json_error(__('No recipients found.', 'ld-pro-dashboard'));
        lddash_notify_many($ids,$title,nl2br(esc_html($msg)),'info',$url);
        wp_send_json_success(['msg'=>sprintf(_n('%d notification sent','%d notifications sent',count($ids), 'ld-pro-dashboard'),count($ids))]);
    };
    return $a;
});

/**
 * Notifications page: filter chips, list with read/delete buttons and (admin / leader) a send form.
 */
function lddash_sec_notifications(){
    $uid=get_current_user_id(); $h=''; foreach(lddash_notif_items($uid,80) as $r) $h.=lddash_notif_row($r);
    $o=lddash_phead(__('Notifications', 'ld-pro-dashboard'),__('Your latest updates.', 'ld-pro-dashboard'),lddash_btn(__('Mark all as read', 'ld-pro-dashboard'),'data-do="notif_readall"','alt','check'));
    $o.='<div class="ld-chips"><button type="button" class="on" data-filter="">' . esc_html__('All', 'ld-pro-dashboard') . '</button><button type="button" data-filter="unread">' . esc_html__('Unread', 'ld-pro-dashboard') . '</button><button type="button" data-filter="read">' . esc_html__('Read', 'ld-pro-dashboard') . '</button></div>';
    $o.='<div class="ld-card ld-nlist">'.($h?:lddash_empty(__('You are all caught up.', 'ld-pro-dashboard'))).'</div>';
    if(lddash_is_admin()||lddash_is_leader()){
        $aud=[]; if(lddash_is_admin()){ $aud['all']=__('All users', 'ld-pro-dashboard'); $aud['leaders']=__('All group leaders', 'ld-pro-dashboard'); $aud['learners']=__('All learners', 'ld-pro-dashboard'); }
        foreach(lddash_leader_groups() as $g) $aud['g'.$g]=sprintf(__('Group: %s', 'ld-pro-dashboard'),get_the_title($g));
        $o.='<div class="ld-card"><h3>' . esc_html__('Send a notification', 'ld-pro-dashboard') . '</h3><form class="ld-form" data-do="notif_send"><div class="ld-fg">'.lddash_fs(__('Send to', 'ld-pro-dashboard'),'aud',$aud).lddash_f(__('Title', 'ld-pro-dashboard'),'title','','text','required').'</div>'
            .lddash_ft(__('Message (optional)', 'ld-pro-dashboard'),'message','',3).lddash_f(__('Link (optional)', 'ld-pro-dashboard'),'url','','url','placeholder="https://"')
            .'<div class="ld-row"><button class="ld-btn" type="submit">'.lddash_icon('send',16).esc_html__('Send', 'ld-pro-dashboard') . '</button></div></form></div>';
    }
    return $o;
}
