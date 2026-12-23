<?php
/**
 * Frontend - reusable HTML renderers (course card, quiz table, learner view, learners list).
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit; // Exit if accessed directly.
}

/**
 * Renders one course card (image, status, progress bar and buttons). In 'manage' mode it also shows a Reset progress button.
 */
function lddash_course_card($c,$ctx='',$uid=0){
    $txt = lddash_cfg()['texts'];
    $st=$c['fin']?'done':($c['pct']>0?'prog':'new'); $lbl=['done'=>__('Completed', 'ld-pro-dashboard'),'prog'=>__('In progress', 'ld-pro-dashboard'),'new'=>__('Not started', 'ld-pro-dashboard')][$st]; $pc=['done'=>'ok','prog'=>'warn','new'=>'mut'][$st];
    $btn_lbl = $c['fin'] ? $txt['course_btn_review'] : ($c['pct']>0 ? $txt['course_btn_continue'] : $txt['course_btn_start']);
    return '<div class="ld-ccard" data-status="'.$st.'">'.($c['thumb']?'<img src="'.esc_url($c['thumb']).'" alt="">':'<div class="ld-ph">'.lddash_icon('book',38).'</div>')
        .'<div class="ld-cb"><span class="ld-pill '.$pc.'">'.$lbl.'</span><h4>'.esc_html($c['title']).'</h4>'.lddash_bar($c['pct'])
        .'<small>'.esc_html(sprintf(__('%1$d / %2$d steps', 'ld-pro-dashboard'),(int)$c['done'],(int)$c['total'])).($c['fin']&&$c['cd']?' · '.esc_html(lddash_date($c['cd'])):'').'</small>'
        .'<div class="ld-row"><a class="ld-btn sm" href="'.esc_url($c['url']).'">'.esc_html($btn_lbl).'</a>'
        .($c['cert']?'<a class="ld-btn sm alt" target="_blank" href="'.esc_url($c['cert']).('">' . esc_html__('Certificate', 'ld-pro-dashboard') . '</a>'):'')
        .($ctx==='manage'?'<button type="button" class="ld-btn sm danger" data-do="reset" data-user="'.(int)$uid.'" data-course="'.$c['id'].('" data-confirm="' . esc_attr__('Are you sure you want to reset progress for this course?', 'ld-pro-dashboard') . '">' . esc_html__('Reset', 'ld-pro-dashboard') . '</button>'):'')
        .'</div></div></div>';
}

/**
 * Renders the quiz results table of one user.
 */
function lddash_quiz_table($uid,$limit=25,$back=''){
    $rows=''; foreach(array_slice(lddash_user_quizzes($uid),0,$limit) as $a){
        $qid=(int)($a['quiz']??0);
        $rows.='<tr><td>'.esc_html($qid?get_the_title($qid):__('Quiz', 'ld-pro-dashboard')).'</td><td>'.esc_html(!empty($a['course'])?get_the_title($a['course']):'—').'</td><td>'.(int)($a['score']??0).' / '.(int)($a['count']??0).'</td><td>'.round($a['percentage']??0).'%</td><td><span class="ld-pill '.(!empty($a['pass'])?'ok':'bad').'">'.(!empty($a['pass'])?__('Passed', 'ld-pro-dashboard'):__('Failed', 'ld-pro-dashboard')).'</span></td><td>'.esc_html(lddash_date($a['time']??0)).'</td><td class="ld-act">'.lddash_quiz_view_btn($uid,$qid,(int)($a['statistic_ref_id']??0),(int)(($a['completed']??0)?:($a['time']??0)),$back).'</td></tr>';
    }
    return $rows?('<div class="ld-tw"><table class="ld-t"><thead><tr><th>' . esc_html__('Quiz', 'ld-pro-dashboard') . '</th><th>' . esc_html__('Course', 'ld-pro-dashboard') . '</th><th>' . esc_html__('Score', 'ld-pro-dashboard') . '</th><th>%</th><th>' . esc_html__('Result', 'ld-pro-dashboard') . '</th><th>' . esc_html__('Date', 'ld-pro-dashboard') . '</th><th></th></tr></thead><tbody>').$rows.'</tbody></table></div>':lddash_empty(lddash_cfg()['texts']['no_quiz']);
}

/**
 * Renders a full learner profile: header, stat boxes, course cards and quiz results. Used by My Learning and the user popup.
 */
function lddash_learner_html($uid,$ctx='self'){
    $u=get_userdata($uid); if(!$u) return lddash_empty(__('User not found.', 'ld-pro-dashboard'));
    $s=lddash_user_summary($uid); $cs=lddash_user_courses($uid);
    $groups=''; if(function_exists('learndash_get_users_group_ids')){ foreach((array)learndash_get_users_group_ids($uid) as $g){ $groups.='<span class="ld-chip">'.esc_html(get_the_title($g)).'</span>'; } }
    $o='<div class="ld-hero"><img src="'.esc_url(get_avatar_url($uid,['size'=>120])).'" alt=""><div><h2>'.esc_html($ctx==='self'?sprintf(__('Welcome back, %s', 'ld-pro-dashboard'),$u->display_name):$u->display_name).'</h2><p>'.esc_html(sprintf(__('%1$s · Last active: %2$s', 'ld-pro-dashboard'),$u->user_email,lddash_date(lddash_last_active($uid)))).'</p><div>'.$groups.'</div></div></div>';
    $o.='<div class="ld-stats">'.lddash_stat(__('Enrolled courses', 'ld-pro-dashboard'),$s['courses'],'book',1).lddash_stat(__('In progress', 'ld-pro-dashboard'),$s['prog'],'clock',3).lddash_stat(__('Completed', 'ld-pro-dashboard'),$s['done'],'check',2).lddash_stat(__('Avg progress', 'ld-pro-dashboard'),$s['avg'].'%','trend',4).lddash_stat(__('Quizzes passed', 'ld-pro-dashboard'),$s['passed'].' / '.$s['quizzes'],'file',5).lddash_stat(__('Certificates', 'ld-pro-dashboard'),$s['certs'],'award',6).'</div>';
    if(function_exists('lddash_learner_overview')) $o.=lddash_learner_overview($uid);   // status donut + activity chart (student.php)
    $o.='<h3 class="ld-h">' . esc_html__('Courses', 'ld-pro-dashboard') . '</h3>';
    if($cs){ $g=''; foreach($cs as $c) $g.=lddash_course_card($c,$ctx==='manage'?'manage':'',$uid); $o.='<div class="ld-cgrid">'.$g.'</div>'; } else $o.=lddash_empty(lddash_cfg()['texts']['empty_courses']);
    return $o.'<h3 class="ld-h">' . esc_html__('Quiz results', 'ld-pro-dashboard') . '</h3>'.lddash_quiz_table($uid,25,$ctx==='manage'?'user':'');   // 'user' = the quiz popup gets a "Back to learner" button
}

/**
 * Renders the searchable, paginated learners table (admins see all users, leaders only their group members).
 */
function lddash_students_list($q='',$page=1){
    $per=(int)lddash_cfg()['per_page']; $args=['number'=>$per,'paged'=>max(1,(int)$page),'orderby'=>'registered','order'=>'DESC','count_total'=>true];
    if($q!==''){ $args['search']='*'.$q.'*'; $args['search_columns']=['user_login','user_email','display_name']; }
    if(!lddash_is_admin()){ $ids=lddash_scope_ids(); if(!$ids) return lddash_empty(__('No learners in your groups yet.', 'ld-pro-dashboard')); $args['include']=$ids; }
    $uq=new WP_User_Query($args); $users=$uq->get_results(); $total=(int)$uq->get_total();
    if(!$users) return lddash_empty(__('No users found.', 'ld-pro-dashboard'));
    $rows='';
    foreach($users as $u){
        $isl=in_array('group_leader',(array)$u->roles,true); $ng=function_exists('learndash_get_users_group_ids')?count((array)learndash_get_users_group_ids($u->ID)):0;
        $rows.='<tr><td><div class="ld-who"><img src="'.esc_url(get_avatar_url($u->ID,['size'=>48])).'" alt=""><div><strong>'.esc_html($u->display_name).'</strong><small>'.esc_html($u->user_email).'</small></div></div></td><td><span class="ld-pill '.($isl?'info':'mut').'">'.($isl?__('Group Leader', 'ld-pro-dashboard'):__('Learner', 'ld-pro-dashboard')).'</span></td><td>'.count((array)learndash_user_get_enrolled_courses($u->ID)).'</td><td>'.$ng.'</td><td>'.esc_html(lddash_date(lddash_last_active($u->ID))).'</td><td class="ld-act"><button type="button" class="ld-btn sm" data-do="modal" data-m="user" data-id="'.$u->ID.'">'.lddash_icon('eye',15).esc_html__('View / Manage', 'ld-pro-dashboard') . '</button></td></tr>';
    }
    $pages=(int)ceil($total/$per); $pg='';
    if($pages>1){ $pg='<div class="ld-pager">'; for($i=1;$i<=$pages;$i++){ $pg.='<button type="button" class="'.($i==$page?'on':'').'" data-do="students_list" data-page="'.$i.'">'.$i.'</button>'; } $pg.='</div>'; }
    return '<div class="ld-tw"><table class="ld-t"><thead><tr><th>' . esc_html__('User', 'ld-pro-dashboard') . '</th><th>' . esc_html__('Role', 'ld-pro-dashboard') . '</th><th>' . esc_html__('Courses', 'ld-pro-dashboard') . '</th><th>' . esc_html__('Groups', 'ld-pro-dashboard') . '</th><th>' . esc_html__('Last active', 'ld-pro-dashboard') . '</th><th></th></tr></thead><tbody>'.$rows.'</tbody></table></div>'.$pg.'<small class="ld-muted">'.esc_html(sprintf(_n('%d user','%d users',(int)$total, 'ld-pro-dashboard'),$total)).'</small>';
}

