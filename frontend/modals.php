<?php
/**
 * Frontend - popup (modal) content builders.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit; // Exit if accessed directly.
}

/**
 * Returns a modal payload that just shows an error message.
 */
function lddash_modal_err($m=''){ return ['title'=>__('Error', 'ld-pro-dashboard'),'html'=>lddash_empty($m!==''?$m:__('Permission denied.', 'ld-pro-dashboard'))]; }

/**
 * Builds tab buttons + tab panes used inside modals.
 */
function lddash_tabs($tabs,$panes){
    $h='<div class="ld-mtabs">'; $i=0; foreach($tabs as $k=>$l){ $h.='<button type="button" class="'.($i++?'':'on').'" data-mtab="'.$k.'">'.esc_html($l).'</button>'; }
    $h.='</div>'; $i=0; foreach($panes as $k=>$p){ $h.='<div class="ld-mpane'.($i++?'':' on').'" data-mp="'.$k.'">'.$p.'</div>'; }
    return $h;
}

/**
 * Modal: manage one learner (enroll / unenroll, add / remove group) plus the full learner view.
 */
function lddash_modal_user($uid){
    if(!lddash_can_manage_user($uid)) return lddash_modal_err(); $u=get_userdata($uid); if(!$u) return lddash_modal_err(__('User not found.', 'ld-pro-dashboard'));
    $p='<div class="ld-panel"><h4>' . esc_html__('Manage learner', 'ld-pro-dashboard') . '</h4><div class="ld-row">'
        .lddash_btn(__('Edit user', 'ld-pro-dashboard'),'data-do="modal" data-m="user_edit" data-id="'.$uid.'"','sm ghost','edit')
        .(get_current_user_id()!== (int)$uid && !in_array('administrator',(array)$u->roles,true) && !in_array('group_leader',(array)$u->roles,true)
            ? lddash_btn(__('Delete user', 'ld-pro-dashboard'),'data-do="user_delete" data-user="'.$uid.'" data-confirm="'.esc_attr__('Permanently delete this user account? This cannot be undone.', 'ld-pro-dashboard').'"','sm danger','trash') : '')
        .'</div></div><div class="ld-panel"><h4>' . esc_html__('Manage learner', 'ld-pro-dashboard') . '</h4>';
    if(lddash_is_admin()){
        $co=[]; foreach(lddash_courses() as $c) $co[$c->ID]=$c->post_title;
        $p.='<div class="ld-inline ld-row">'.lddash_fs(__('Course', 'ld-pro-dashboard'),'course',$co).lddash_btn(__('Enroll', 'ld-pro-dashboard'),'data-do="course_enrol" data-user="'.$uid.'"','sm').lddash_btn(__('Unenroll', 'ld-pro-dashboard'),'data-do="course_unenrol" data-user="'.$uid.'"','sm danger').'</div>';
    }
    $go=[]; foreach(lddash_leader_groups() as $g) $go[$g]=get_the_title($g);
    if($go) $p.='<div class="ld-inline ld-row">'.lddash_fs(__('Group', 'ld-pro-dashboard'),'group',$go).lddash_btn(__('Add to group', 'ld-pro-dashboard'),'data-do="group_add" data-user="'.$uid.'"','sm').lddash_btn(__('Remove from group', 'ld-pro-dashboard'),'data-do="group_remove" data-user="'.$uid.'"','sm danger').'</div>';
    return ['title'=>$u->display_name,'html'=>$p.'</div>'.lddash_learner_html($uid,'manage')];
}

/**
 * Modal: edit a learner's basic WordPress account details.
 */
function lddash_modal_user_edit($uid){
    if(!lddash_can_manage_user($uid)) return lddash_modal_err();
    $u=get_userdata($uid); if(!$u) return lddash_modal_err(__('User not found.', 'ld-pro-dashboard'));
    if(in_array('administrator',(array)$u->roles,true) || in_array('group_leader',(array)$u->roles,true)) return lddash_modal_err(__('This account role cannot be edited here.', 'ld-pro-dashboard'));
    $h='<form class="ld-form" data-do="user_update"><input type="hidden" name="user" value="'.(int)$uid.'"><div class="ld-fg">'
        .lddash_f(__('First name', 'ld-pro-dashboard'),'first_name',$u->first_name)
        .lddash_f(__('Last name', 'ld-pro-dashboard'),'last_name',$u->last_name)
        .lddash_f(__('Display name', 'ld-pro-dashboard'),'display_name',$u->display_name,'text','required')
        .lddash_f(__('Email', 'ld-pro-dashboard'),'email',$u->user_email,'email','required')
        .lddash_f(__('New password (leave blank to keep current)', 'ld-pro-dashboard'),'password','','password','autocomplete="new-password"')
        .'</div>'.(function_exists('lddash_edituser_extra_html')?lddash_edituser_extra_html($uid):'').'<div class="ld-row"><button type="submit" class="ld-btn">' . esc_html__('Save changes', 'ld-pro-dashboard') . '</button></div></form>';
    return ['title'=>sprintf(__('Edit user — %s', 'ld-pro-dashboard'),$u->display_name),'html'=>$h];
}

/**
 * Modal: create or manage a group - overview, members, courses, leaders and settings.
 */
function lddash_modal_group($gid){
    $admin=lddash_is_admin(); $mine=lddash_leader_groups();
    if($gid&&!in_array($gid,$mine,true)) return lddash_modal_err();
    $form='<form class="ld-form" data-do="save_group"><input type="hidden" name="id" value="'.(int)$gid.'">'.lddash_f(__('Group name', 'ld-pro-dashboard'),'title',$gid?get_the_title($gid):'','text','required').lddash_ft(__('Description', 'ld-pro-dashboard'),'content',$gid?get_post_field('post_content',$gid):'',4)
        .'<div class="ld-row"><button class="ld-btn" type="submit">'.($gid?__('Save changes', 'ld-pro-dashboard'):__('Create group', 'ld-pro-dashboard')).'</button>'.($gid?'<button type="button" class="ld-btn danger" data-do="delete_group" data-id="'.$gid.('" data-confirm="' . esc_attr__('Move group to trash?', 'ld-pro-dashboard') . '">' . esc_html__('Delete', 'ld-pro-dashboard') . '</button>'):'').'</div></form>';
    if(!$gid){ return $admin?['title'=>__('New group', 'ld-pro-dashboard'),'html'=>$form]:lddash_modal_err(); }
    $d=lddash_group_data($gid);
    $prow=''; $mrow='';
    foreach($d['members'] as $m){
        $prow.='<tr><td>'.esc_html($m['name']).'<small>'.esc_html($m['email']).'</small></td><td>'.lddash_bar($m['avg']).'</td><td>'.$m['done'].' / '.count($d['courses']).'</td><td>'.esc_html(lddash_date($m['last'])).'</td><td class="ld-act"><button type="button" class="ld-btn sm ghost" data-do="modal" data-m="user" data-id="'.$m['id'].'">' . esc_html__('View', 'ld-pro-dashboard') . '</button></td></tr>';
        $mrow.='<tr><td>'.esc_html($m['name']).'<small>'.esc_html($m['email']).'</small></td><td class="ld-act"><button type="button" class="ld-btn sm danger" data-do="group_remove" data-user="'.$m['id'].'" data-group="'.$gid.'" data-confirm="' . esc_attr__('Remove learner from group?', 'ld-pro-dashboard') . '">' . esc_html__('Remove', 'ld-pro-dashboard') . '</button></td></tr>';
    }
    $seatbox=''; if(function_exists('lddash_mem_for_group')&&($cm=lddash_mem_for_group($gid))){ $used=lddash_seat_used($gid); $seatbox='<div class="ld-panel"><h4>'.lddash_icon('key',15).' '.esc_html__('Company seats', 'ld-pro-dashboard').'</h4><b>'.$used.' / '.((int)$cm->seats?:'∞').'</b> ' . esc_html__('employee seats used', 'ld-pro-dashboard').((int)$cm->seats&&$used>=(int)$cm->seats?(' — <span class="ld-pill bad">' . esc_html__('limit reached', 'ld-pro-dashboard') . '</span>'):'').'<small>' . esc_html__('Group leaders do not use a seat. Need more? Request seats on the Membership page.', 'ld-pro-dashboard') . '</small></div>'; }
    elseif(function_exists('lddash_seat_box')) $seatbox=lddash_seat_box($gid);   // seats bought through WooCommerce or set by the admin
    $ov='<div class="ld-stats sm">'.lddash_stat(__('Members', 'ld-pro-dashboard'),count($d['members']),'users',1).lddash_stat(__('Courses', 'ld-pro-dashboard'),count($d['courses']),'book',2).lddash_stat(__('Avg progress', 'ld-pro-dashboard'),$d['avg'].'%','trend',4).'</div>'.$seatbox
        .($prow?('<div class="ld-tw flat"><table class="ld-t"><thead><tr><th>' . esc_html__('Learner', 'ld-pro-dashboard') . '</th><th>' . esc_html__('Avg progress', 'ld-pro-dashboard') . '</th><th>' . esc_html__('Completed', 'ld-pro-dashboard') . '</th><th>' . esc_html__('Last active', 'ld-pro-dashboard') . '</th><th></th></tr></thead><tbody>').$prow.'</tbody></table></div>':lddash_empty(__('No members yet.', 'ld-pro-dashboard')));
    $mem=($admin?lddash_picker('group_add',['group'=>$gid]):'').(function_exists('lddash_seat_full_html')?lddash_seat_full_html($gid):'').'<div class="ld-inline"><label class="ld-f"><span>' . esc_html__('Add by email (comma / new line)', 'ld-pro-dashboard') . '</span><textarea name="emails" rows="2" placeholder="' . esc_attr__('a@x.com, b@y.com', 'ld-pro-dashboard') . '"></textarea></label><div class="ld-row">'.lddash_btn(__('Add learners', 'ld-pro-dashboard'),'data-do="group_add_emails" data-group="'.$gid.'"','sm').lddash_btn(__('Create new learner', 'ld-pro-dashboard'),'data-do="modal" data-m="newuser" data-group="'.$gid.'"','sm ghost','plus').'</div></div>'
        .'<h4 class="ld-h">'.esc_html(sprintf(__('Members (%d)', 'ld-pro-dashboard'),count($d['members']))).'</h4>'.($mrow?('<div class="ld-tw flat"><table class="ld-t"><thead><tr><th>' . esc_html__('Learner', 'ld-pro-dashboard') . '</th><th></th></tr></thead><tbody>').$mrow.'</tbody></table></div>':lddash_empty(__('No members yet.', 'ld-pro-dashboard')));
    $cl=''; $copts=[];
    foreach($d['courses'] as $c) $cl.='<div class="ld-li"><div style="flex:1"><strong>'.esc_html(get_the_title($c)).'</strong></div>'.($admin?'<button type="button" class="ld-btn sm danger" data-do="group_course_remove" data-group="'.$gid.'" data-course="'.$c.('">' . esc_html__('Remove', 'ld-pro-dashboard') . '</button>'):'').'</div>';
    if($admin){ foreach(lddash_courses() as $c){ if(!in_array($c->ID,$d['courses'],true)) $copts[$c->ID]=$c->post_title; } }
    $crs='<h4 class="ld-h" style="margin-top:0">'.esc_html(sprintf(__('Assigned courses (%d)', 'ld-pro-dashboard'),count($d['courses']))).'</h4>'.($cl?:lddash_empty(__('No course assigned.', 'ld-pro-dashboard'))).($copts?'<div class="ld-inline ld-row">'.lddash_fs(__('Assign course', 'ld-pro-dashboard'),'course',$copts).lddash_btn(__('Assign', 'ld-pro-dashboard'),'data-do="group_course_add" data-group="'.$gid.'"','sm').'</div>':'');
    $tabs=['ov'=>__('Overview', 'ld-pro-dashboard'),'mem'=>__('Members', 'ld-pro-dashboard'),'crs'=>__('Courses', 'ld-pro-dashboard')]; $panes=['ov'=>$ov,'mem'=>$mem,'crs'=>$crs];
    if($admin){
        $ll=''; foreach($d['leaders'] as $l) $ll.='<div class="ld-li"><div style="flex:1"><strong>'.esc_html(lddash_uname($l)).'</strong></div><button type="button" class="ld-btn sm danger" data-do="group_leader_remove" data-group="'.$gid.'" data-user="'.$l.'">' . esc_html__('Remove', 'ld-pro-dashboard') . '</button></div>';
        $tabs['ldr']=__('Leaders', 'ld-pro-dashboard'); $panes['ldr']=lddash_picker('group_leader_add',['group'=>$gid]).'<h4 class="ld-h">'.esc_html(sprintf(__('Group leaders (%d)', 'ld-pro-dashboard'),count($d['leaders']))).'</h4>'.($ll?:lddash_empty(__('No leader assigned.', 'ld-pro-dashboard')));
        $tabs['set']=__('Settings', 'ld-pro-dashboard'); $panes['set']=$form;
    }
    return ['title'=>$d['title'],'html'=>lddash_tabs($tabs,$panes)];
}

/**
 * Modal (admin): assign or remove groups for one group leader.
 */
function lddash_modal_leader($uid){
    if(!lddash_is_admin()) return lddash_modal_err(); $u=get_userdata($uid); if(!$u) return lddash_modal_err(__('User not found.', 'ld-pro-dashboard'));
    $mine=array_map('intval',(array)learndash_get_administrators_group_ids($uid)); $o='';
    foreach(lddash_all_groups() as $g){ $on=in_array($g,$mine,true); $o.='<div class="ld-li"><div style="flex:1"><strong>'.esc_html(get_the_title($g)).'</strong></div><button type="button" class="ld-btn sm '.($on?'danger':'').'" data-do="leader_toggle" data-user="'.$uid.'" data-group="'.$g.'" data-on="'.($on?0:1).'">'.($on?__('Remove', 'ld-pro-dashboard'):__('Assign', 'ld-pro-dashboard')).'</button></div>'; }
    return ['title'=>sprintf(__('Groups — %s', 'ld-pro-dashboard'),$u->display_name),'html'=>$o?:lddash_empty(__('No groups yet.', 'ld-pro-dashboard'))];
}

/**
 * Modal: create a new learner or group leader account (optional group, course and welcome email).
 */
function lddash_modal_newuser($role,$gid){
    $admin=lddash_is_admin(); $f=(($gid&&function_exists('lddash_seat_full_html'))?lddash_seat_full_html($gid):'').'<form class="ld-form" data-do="user_create"><div class="ld-fg">'.lddash_f(__('First name', 'ld-pro-dashboard'),'first','', 'text').lddash_f(__('Last name', 'ld-pro-dashboard'),'last','').lddash_f(__('Email', 'ld-pro-dashboard'),'email','','email','required').lddash_f(__('Username (optional)', 'ld-pro-dashboard'),'username','').lddash_f(__('Password (blank = auto)', 'ld-pro-dashboard'),'password','','password','autocomplete="new-password"');
    if($admin) $f.=lddash_fs(__('Role', 'ld-pro-dashboard'),'role',['student'=>__('Learner', 'ld-pro-dashboard'),'group_leader'=>__('Group Leader', 'ld-pro-dashboard')],$role==='group_leader'?'group_leader':'student');
    $go=['0'=>__('— No group —', 'ld-pro-dashboard')]; foreach(lddash_leader_groups() as $g) $go[$g]=get_the_title($g);
    $f.=lddash_fs(__('Add to group', 'ld-pro-dashboard'),'group',$go,$gid);
    if($admin){ $co=['0'=>__('— No course —', 'ld-pro-dashboard')]; foreach(lddash_courses() as $c) $co[$c->ID]=$c->post_title; $f.=lddash_fs(__('Enroll in course', 'ld-pro-dashboard'),'course',$co); }
    $f.='</div>'.(function_exists('lddash_newuser_extra_html')?lddash_newuser_extra_html():'').'<label class="ld-chk"><input type="checkbox" name="notify" value="1" checked> ' . esc_html__('Send welcome email', 'ld-pro-dashboard') . '</label><div class="ld-row"><button class="ld-btn" type="submit">' . esc_html__('Create account', 'ld-pro-dashboard') . '</button></div></form>';
    return ['title'=>__('New account', 'ld-pro-dashboard'),'html'=>$f];
}

