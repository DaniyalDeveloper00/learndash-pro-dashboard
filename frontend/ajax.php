<?php
/**
 * Frontend - AJAX handler + CSV helpers.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit; // Exit if accessed directly.
}

/**
 * Builds one CSV row (learner, course, progress, status) for the reports.
 */
function lddash_csv_row($group,$uid,$cid){
    $u=get_userdata($uid); if(!$u) return null; $p=lddash_progress($uid,$cid);
    $cd=function_exists('learndash_user_get_course_completed_date')?(int)learndash_user_get_course_completed_date($uid,$cid):0; $fin=($cd>0||$p['pct']>=100);
    return [$group,$u->display_name,$u->user_email,get_the_title($cid),$fin?100:$p['pct'],$p['done'],$p['total'],$fin?__('Completed', 'ld-pro-dashboard'):($p['pct']>0?__('In progress', 'ld-pro-dashboard'):__('Not started', 'ld-pro-dashboard')),$cd?lddash_date($cd):''];
}

/**
 * Converts an array of rows into CSV text.
 */
function lddash_csv_out($rows){ $f=fopen('php://temp','r+'); foreach($rows as $r) fputcsv($f,$r); rewind($f); $s=stream_get_contents($f); fclose($f); return $s; }

/**
 * Clears the cached enrolled-user lists of all courses of a group (called after group membership changes).
 */
function lddash_flush_course_cache($gid){ foreach(lddash_group_courses($gid) as $c) delete_transient('lddash_cu_'.$c); }

/**
 * Single AJAX endpoint (wp_ajax_lddash) for the whole dashboard. Every button / form sends a 'do' value and this switch runs it.
 * Security: nonce check + role checks inside each case (admin / group leader / student).
 */
add_action('wp_ajax_lddash',function(){
    check_ajax_referer('lddash','nonce');
    if(!lddash_ok()) wp_send_json_error(__('LearnDash is not active.', 'ld-pro-dashboard'));
    $do=sanitize_key($_POST['do']??''); $admin=lddash_is_admin(); $priv=$admin||lddash_is_leader();
    // Learners may only run these actions (other modules add theirs with the 'lddash_student_actions' filter).
    $student_ok=array_merge(['section','profile_save'],(array)apply_filters('lddash_student_actions',[]));
    if(!$priv&&!in_array($do,$student_ok,true)) wp_send_json_error(__('Permission denied.', 'ld-pro-dashboard'));
    $uid=absint($_POST['user']??0); $cid=absint($_POST['course']??0); $gid=absint($_POST['group']??0); $id=absint($_POST['id']??0);
    $mine=lddash_leader_groups(); $own=function($g) use($mine){ return $g && in_array((int)$g,$mine,true); };
    $ok=function($d=[]){ wp_send_json_success($d); }; $no=function($m=''){ wp_send_json_error($m!==''?$m:__('Permission denied.', 'ld-pro-dashboard')); };
    // Modules (content, reports, notifications, membership) register their actions here: do => function($x).
    $x=['do'=>$do,'admin'=>$admin,'priv'=>$priv,'uid'=>$uid,'cid'=>$cid,'gid'=>$gid,'id'=>$id,'mine'=>$mine];
    $ext=(array)apply_filters('lddash_ajax_actions',[]);
    if(isset($ext[$do])&&is_callable($ext[$do])){ call_user_func($ext[$do],$x); wp_send_json_success(); }
    switch($do){
        // Load a sidebar page (dashboard, courses, groups ...).
        case 'section':
            $ok(['html'=>lddash_section(sanitize_key($_POST['sec']??'dashboard'))]);
        // Reload the learners table (search / pagination).
        case 'students_list':
            $ok(['html'=>lddash_students_list(sanitize_text_field($_POST['q']??''),absint($_POST['page']??1))]);
        // Build the content of a popup (user, course, group, leader, new account).
        case 'modal':
            $m=sanitize_key($_POST['m']??'');
            if($m==='user') $r=lddash_modal_user($id);
            elseif($m==='course') $r=lddash_modal_course($id);
            elseif($m==='group') $r=lddash_modal_group($id);
            elseif($m==='leader') $r=lddash_modal_leader($id);
            elseif($m==='newuser') $r=lddash_modal_newuser(sanitize_key($_POST['role']??''),$gid);
            elseif($m==='user_edit') $r=lddash_modal_user_edit($id);
            elseif($m==='addleader'&&$admin) $r=['title'=>__('Add group leader', 'ld-pro-dashboard'),'html'=>'<p class="ld-muted">' . esc_html__('Search for a user — they will be granted the Group Leader role.', 'ld-pro-dashboard') . '</p>'.lddash_picker('leader_add')];
            else { $r=apply_filters('lddash_modal_'.$m,null,$id,$gid,$uid); if(!is_array($r)) $r=lddash_modal_err(); }   // content / term / plan / grant ...
            $ok($r);
        // Live user search for the picker box (admin only). Only whitelisted actions are allowed.
        case 'user_search':
            if(!$admin) $no(); $pdo=sanitize_key($_POST['pdo']??''); if(!in_array($pdo,['course_enrol','group_add','group_leader_add','leader_add'],true)) $no();
            $t=sanitize_text_field($_POST['term']??''); if(strlen($t)<2) $ok(['html'=>'']);
            $h=''; foreach(get_users(['number'=>8,'search'=>'*'.$t.'*','search_columns'=>['user_login','user_email','display_name']]) as $u){
                $h.='<div class="ld-pr"><span><b>'.esc_html($u->display_name).'</b><small>'.esc_html($u->user_email).'</small></span><button type="button" class="ld-btn sm" data-do="'.$pdo.'" data-user="'.$u->ID.'" data-course="'.$cid.'" data-group="'.$gid.'">' . esc_html__('Add', 'ld-pro-dashboard') . '</button></div>';
            }
            $ok(['html'=>$h?:('<div class="ld-pr"><small>' . esc_html__('No users found.', 'ld-pro-dashboard') . '</small></div>')]);
        /* ----- course ----- */
        // Enroll / unenroll a learner in a course (admin only).
        case 'course_enrol': case 'course_unenrol':
            if(!$admin||!$uid||!$cid) $no(); ld_update_course_access($uid,$cid,$do==='course_unenrol'); delete_transient('lddash_cu_'.$cid);
            $ok(['msg'=>$do==='course_enrol'?__('Enrolled', 'ld-pro-dashboard'):__('Unenrolled', 'ld-pro-dashboard')]);
        // Assign / remove a course to or from a group (admin only). Works from the course popup and the group popup.
        case 'course_group_add': case 'course_group_remove': case 'group_course_add': case 'group_course_remove':
            if(!$admin||!$gid||!$cid) $no(); $cur=lddash_group_courses($gid); $add=(substr($do,-3)==='add');
            if($add) $cur[]=$cid; else $cur=array_diff($cur,[$cid]);
            learndash_set_group_enrolled_courses($gid,array_values(array_unique($cur))); delete_transient('lddash_cu_'.$cid);
            $ok(['msg'=>$add?__('Course assigned', 'ld-pro-dashboard'):__('Course removed', 'ld-pro-dashboard')]);
        // Reset a learner's progress in a course (admin, or the leader of that learner).
        case 'reset':
            if(!$uid||!$cid||!lddash_can_manage_user($uid)) $no(); learndash_delete_course_progress($cid,$uid); $ok(['msg'=>__('Progress reset', 'ld-pro-dashboard')]);
        /* ----- group ----- */
        // Create or update a group (admin only).
        case 'save_group':
            if(!$admin) $no(); $title=sanitize_text_field($_POST['title']??''); if($title==='') $no(__('Name is required.', 'ld-pro-dashboard'));
            $a=['post_type'=>'groups','post_title'=>$title,'post_content'=>wp_kses_post($_POST['content']??''),'post_status'=>'publish'];
            if($id){ $a['ID']=$id; $r=wp_update_post($a,true); } else $r=wp_insert_post($a,true);
            if(is_wp_error($r)) $no($r->get_error_message());
            if($id) $ok(['msg'=>__('Group saved', 'ld-pro-dashboard')]); $ok(['msg'=>__('Group created', 'ld-pro-dashboard'),'open'=>['m'=>'group','id'=>$r]]);
        // Move a group to trash (admin only).
        case 'delete_group':
            if(!$admin||!$id) $no(); wp_trash_post($id); $ok(['msg'=>__('Group deleted', 'ld-pro-dashboard'),'close'=>true,'reload'=>false]);
        // Add / remove a learner to or from a group.
        case 'group_add': case 'group_remove':
            if(!$uid||!$own($gid)) $no();
            if($do==='group_remove'&&!$admin&&!in_array($uid,lddash_group_users($gid),true)) $no();
            if($do==='group_add'&&!$admin) $no();
            ld_update_group_access($uid,$gid,$do==='group_remove'); lddash_flush_course_cache($gid);
            $ok(['msg'=>$do==='group_add'?__('Added to group', 'ld-pro-dashboard'):__('Removed from group', 'ld-pro-dashboard')]);
        // Add many learners to a group by pasting their emails.
        case 'group_add_emails':
            if(!$own($gid)) $no(); $list=array_values(array_unique(preg_split('/[\s,;]+/',(string)($_POST['emails']??''),-1,PREG_SPLIT_NO_EMPTY)));
            if(!$list) $no(__('Please enter at least one email.', 'ld-pro-dashboard'));
            $n=0; $miss=[]; $bad=[]; $already=0; $full=0;
            foreach($list as $em){
                $em=sanitize_email($em); if(!is_email($em)){ $bad[]=$em; continue; }
                $u=get_user_by('email',$em); if(!$u){ $miss[]=$em; continue; }
                if(in_array($u->ID,lddash_group_users($gid),true)){ $already++; continue; }
                if(function_exists('lddash_seat_left')){ $left=lddash_seat_left($gid); if($left!==null&&$left<1){ $full++; continue; } }   // company seat limit
                ld_update_group_access($u->ID,$gid,false); $n++;
            }
            lddash_flush_course_cache($gid);
            // Result shown inside the group popup (a toast alone was easy to miss, e.g. behind a chat bubble).
            $lines=[];
            if($n) $lines[]=esc_html(sprintf(_n('%d learner added to the group.','%d learners added to the group.',$n, 'ld-pro-dashboard'),$n));
            if($already) $lines[]=esc_html(sprintf(_n('%d was already in the group.','%d were already in the group.',$already, 'ld-pro-dashboard'),$already));
            if($miss) $lines[]='<b>'.esc_html__('No account found for:', 'ld-pro-dashboard').'</b> '.esc_html(implode(', ',$miss)).'<br><small>'.esc_html__('Create their accounts first with "Create new learner", then add them.', 'ld-pro-dashboard').'</small> <button type="button" class="ld-btn sm" data-do="modal" data-m="newuser" data-group="'.(int)$gid.'">'.esc_html__('Create new learner', 'ld-pro-dashboard').'</button>';
            if($bad) $lines[]='<b>'.esc_html__('Not a valid email:', 'ld-pro-dashboard').'</b> '.esc_html(implode(', ',$bad));
            if($full){ $fh=function_exists('lddash_seat_full_html')?lddash_seat_full_html($gid):'';
                $lines[]=$fh!==''?'<b>'.esc_html(sprintf(_n('%d skipped: no seats left.','%d skipped: no seats left.',$full, 'ld-pro-dashboard'),$full)).'</b><br>'.preg_replace('#^<div class="ld-note bad" role="status"><div>|</div></div>$#','',$fh)
                    :'<b>'.esc_html(sprintf(_n('%d skipped: no seats left.','%d skipped: no seats left.',$full, 'ld-pro-dashboard'),$full)).'</b> '.esc_html__('Request more seats in Membership.', 'ld-pro-dashboard'); }
            $type=$n&&!$miss&&!$bad&&!$full?'ok':($n?'warn':'bad');
            $ok(['note'=>['type'=>$type,'html'=>implode('<br>',$lines),'text'=>wp_strip_all_tags(implode(' ',$lines))]]);
        // Add / remove a group leader of one group (admin only).
        case 'group_leader_add': case 'group_leader_remove':
            if(!$admin||!$uid||!$gid) $no(); $u=get_userdata($uid); if(!$u) $no(__('User not found.', 'ld-pro-dashboard'));
            if($do==='group_leader_add'){ if(!in_array('group_leader',(array)$u->roles,true)) $u->add_role('group_leader'); ld_update_leader_group_access($uid,$gid,false); }
            else ld_update_leader_group_access($uid,$gid,true);
            $ok(['msg'=>__('Updated', 'ld-pro-dashboard')]);
        /* ----- leaders ----- */
        // Give an existing user the Group Leader role (admin only).
        case 'leader_add':
            if(!$admin||!$uid) $no(); $u=get_userdata($uid); if(!$u) $no(__('User not found.', 'ld-pro-dashboard')); $u->add_role('group_leader'); $ok(['msg'=>__('Group Leader role granted', 'ld-pro-dashboard'),'close'=>true]);
        // Remove the Group Leader role and all its group assignments (admin only).
        case 'leader_remove':
            if(!$admin||!$uid) $no(); $u=get_userdata($uid); if(!$u) $no(__('User not found.', 'ld-pro-dashboard'));
            foreach((array)learndash_get_administrators_group_ids($uid) as $g) ld_update_leader_group_access($uid,$g,true);
            $u->remove_role('group_leader'); if(!$u->roles) $u->add_role(get_option('default_role','subscriber')); $ok(['msg'=>__('Leader role removed', 'ld-pro-dashboard')]);
        // Assign / unassign one group to a leader from the leader popup (admin only).
        case 'leader_toggle':
            if(!$admin||!$uid||!$gid) $no(); ld_update_leader_group_access($uid,$gid,empty($_POST['on'])); $ok(['msg'=>__('Updated', 'ld-pro-dashboard')]);
        /* ----- users ----- */
        // Create a new learner / group leader account, optionally add to group + course and send welcome email.
        case 'user_create':
            $email=sanitize_email($_POST['email']??''); if(!is_email($email)) $no(__('Please enter a valid email.', 'ld-pro-dashboard')); if(email_exists($email)) $no(__('This email is already registered.', 'ld-pro-dashboard'));
            $first=sanitize_text_field($_POST['first']??''); $last=sanitize_text_field($_POST['last']??'');
            $login=sanitize_user($_POST['username']??'',true); if(!$login) $login=sanitize_user(strstr($email,'@',true),true); if(username_exists($login)) $login.=wp_rand(10,99);
            $pass=(string)($_POST['password']??''); if($pass==='') $pass=wp_generate_password(12);
            $role=($admin&&($_POST['role']??'')==='group_leader')?'group_leader':get_option('default_role','subscriber');
            if($gid&&!$own($gid)) $no();
            if(!$admin&&!$gid) $no(__('Please select a group.', 'ld-pro-dashboard'));
            if($gid&&function_exists('lddash_seat_left')){ $left=lddash_seat_left($gid); if($left!==null&&$left<1){   // no seats left: refuse, show the "buy more seats" box in the popup
                $fh=function_exists('lddash_seat_full_html')?lddash_seat_full_html($gid):''; if($fh==='') $no(__('Seat limit reached for this company. Request more seats in the Membership page.', 'ld-pro-dashboard'));
                $ok(['keep'=>1,'note'=>['type'=>'bad','html'=>preg_replace('#^<div class="ld-note bad" role="status"><div>|</div></div>$#','',$fh),'text'=>trim(wp_strip_all_tags($fh))]]); } }
            $verr=apply_filters('lddash_user_create_errors','',$_POST); if($verr) $no($verr);   // registration fields (ACF) + data consent
            $nid=wp_insert_user(['user_login'=>$login,'user_email'=>$email,'user_pass'=>$pass,'first_name'=>$first,'last_name'=>$last,'display_name'=>trim($first.' '.$last)?:$login,'role'=>$role]);
            if(is_wp_error($nid)) $no($nid->get_error_message());
            do_action('lddash_user_created',$nid,$_POST);
            if($gid) ld_update_group_access($nid,$gid,false); if($admin&&$cid){ ld_update_course_access($nid,$cid,false); delete_transient('lddash_cu_'.$cid); }
            if(!empty($_POST['notify'])) wp_new_user_notification($nid,null,'user');
            $ok(['msg'=>__('Account created', 'ld-pro-dashboard'),'close'=>true]);
        // Update a learner account (admin, or a leader managing a learner in their own group).
        case 'user_update':
            $target=absint($_POST['user']??0);
            if(!$target || !lddash_can_manage_user($target)) $no();
            $tu=get_userdata($target); if(!$tu) $no(__('User not found.', 'ld-pro-dashboard'));
            if(in_array('administrator',(array)$tu->roles,true) || in_array('group_leader',(array)$tu->roles,true)) $no(__('This account role cannot be edited here.', 'ld-pro-dashboard'));
            $email=sanitize_email($_POST['email']??'');
            if(!is_email($email)) $no(__('Please enter a valid email.', 'ld-pro-dashboard'));
            $existing=email_exists($email); if($existing && (int)$existing!==$target) $no(__('This email belongs to another account.', 'ld-pro-dashboard'));
            $display=sanitize_text_field($_POST['display_name']??'');
            if($display==='') $no(__('Display name is required.', 'ld-pro-dashboard'));
            $args=['ID'=>$target,'first_name'=>sanitize_text_field($_POST['first_name']??''),'last_name'=>sanitize_text_field($_POST['last_name']??''),'display_name'=>$display,'user_email'=>$email];
            $password=(string)($_POST['password']??'');
            if($password!==''){ if(strlen($password)<8) $no(__('Password must be at least 8 characters.', 'ld-pro-dashboard')); $args['user_pass']=$password; }
            $verr=apply_filters('lddash_user_update_errors','',$_POST,$target); if($verr) $no($verr);   // registration fields (ACF)
            $updated=wp_update_user($args); if(is_wp_error($updated)) $no($updated->get_error_message());
            do_action('lddash_user_updated',$target,$_POST);
            $ok(['msg'=>__('User updated', 'ld-pro-dashboard'),'close'=>true]);
        // Permanently delete a learner account (admin, or leader managing a learner in their own group).
        case 'user_delete':
            $target=$uid;
            if(!$target || $target===get_current_user_id() || !lddash_can_manage_user($target)) $no();
            $tu=get_userdata($target); if(!$tu) $no(__('User not found.', 'ld-pro-dashboard'));
            if(in_array('administrator',(array)$tu->roles,true) || in_array('group_leader',(array)$tu->roles,true)) $no(__('Only learner accounts can be deleted here.', 'ld-pro-dashboard'));
            if(!function_exists('wp_delete_user')) require_once ABSPATH.'wp-admin/includes/user.php';
            if(!wp_delete_user($target,get_current_user_id())) $no(__('The user could not be deleted.', 'ld-pro-dashboard'));
            $ok(['msg'=>__('User deleted', 'ld-pro-dashboard'),'close'=>true,'reload'=>false]);
        // Save the logged-in user's own profile (name, email, optional new password).
        case 'profile_save':
            $me=get_current_user_id(); $a=['ID'=>$me,'first_name'=>sanitize_text_field($_POST['first_name']??''),'last_name'=>sanitize_text_field($_POST['last_name']??''),'display_name'=>sanitize_text_field($_POST['display_name']??'')];
            $em=sanitize_email($_POST['email']??''); if(!is_email($em)) $no(__('Please enter a valid email.', 'ld-pro-dashboard')); $ex=email_exists($em); if($ex&&$ex!==$me) $no(__('This email belongs to another account.', 'ld-pro-dashboard')); $a['user_email']=$em;
            $pw=(string)($_POST['password']??''); $rel=false;
            if($pw!==''){ if(strlen($pw)<8) $no(__('Password must be at least 8 characters.', 'ld-pro-dashboard')); if($pw!==(string)($_POST['password2']??'')) $no(__('Passwords do not match.', 'ld-pro-dashboard')); $a['user_pass']=$pw; $rel=true; }
            $verr=apply_filters('lddash_profile_save_errors','',$_POST,$me); if($verr) $no($verr);   // registration fields (ACF)
            $r=wp_update_user($a); if(is_wp_error($r)) $no($r->get_error_message());
            do_action('lddash_profile_saved',$me,$_POST);
            if($rel){ wp_set_auth_cookie($me,true); }
            $ok(['msg'=>__('Profile updated', 'ld-pro-dashboard'),'reload'=>$rel]);
        // Generate a CSV report (site / course / group / quizzes) and return it to the browser for download.
        case 'csv':
            $scope=sanitize_key($_POST['scope']??''); $rows=[[__('Group', 'ld-pro-dashboard'),__('Learner', 'ld-pro-dashboard'),__('Email', 'ld-pro-dashboard'),__('Course', 'ld-pro-dashboard'),__('Progress %', 'ld-pro-dashboard'),__('Steps done', 'ld-pro-dashboard'),__('Total steps', 'ld-pro-dashboard'),__('Status', 'ld-pro-dashboard'),__('Completed on', 'ld-pro-dashboard')]]; $name='learndash-report-'.$scope.'-'.date('Y-m-d').'.csv';
            if($scope==='site'){ if(!$admin) $no(); foreach(lddash_courses() as $c){ foreach(lddash_course_user_ids($c->ID) as $u){ $r=lddash_csv_row('—',$u,$c->ID); if($r) $rows[]=$r; } } }
            elseif($scope==='course'){ if(!$admin||!$id) $no(); foreach(lddash_course_user_ids($id) as $u){ $r=lddash_csv_row('—',$u,$id); if($r) $rows[]=$r; } }
            elseif($scope==='quizzes'){ $rows=[[__('Learner', 'ld-pro-dashboard'),__('Quiz', 'ld-pro-dashboard'),__('Course', 'ld-pro-dashboard'),__('Score', 'ld-pro-dashboard'),__('Percent', 'ld-pro-dashboard'),__('Result', 'ld-pro-dashboard'),__('Date', 'ld-pro-dashboard')]]; foreach(lddash_quiz_rows(5000,$admin?null:lddash_scope_ids()) as $r){ $rows[]=[lddash_uname($r->user_id),get_the_title($r->post_id),$r->course_id?get_the_title($r->course_id):'',$r->score!==null?$r->score.'/'.$r->cnt:'',$r->pct!==null?round($r->pct):'',$r->activity_status?__('Passed', 'ld-pro-dashboard'):__('Failed', 'ld-pro-dashboard'),lddash_date($r->activity_updated)]; } }
            else{
                $list=($scope==='group')?($own($id)?[$id]:[]):$mine;
                foreach($list as $g){ foreach(lddash_group_users($g) as $u){ foreach(lddash_group_courses($g) as $c){ $r=lddash_csv_row(get_the_title($g),$u,$c); if($r) $rows[]=$r; } } }
            }
            $ok(lddash_export_payload($rows,$name));   // CSV by default, Excel when the button sent data-fmt="xlsx"
    }
    $no(__('Unknown action.', 'ld-pro-dashboard'));
});
