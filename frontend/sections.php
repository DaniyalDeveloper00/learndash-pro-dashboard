<?php
/**
 * Frontend - sidebar menu + the AJAX pages (sections) for admin, group leader and student.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit; // Exit if accessed directly.
}

/**
 * Returns the sidebar menu for a role as a flat array in display order.
 * Normal item:   'key' => ['Label','icon']
 * Group heading: '_key' => ['Heading','',collapsed_by_default]   (the shell turns headings into collapsible groups)
 * Taxonomy pages are generated dynamically as 'tax__{taxonomy}'. Only post types that exist on the site are listed.
 */
function lddash_menu_full($role){
    static $cache=[]; if(isset($cache[$role])) return $cache[$role];
    $m=[]; $add=function($k,$l,$i) use(&$m){ $m[$k]=[$l,$i]; }; $head=function($k,$l,$closed=false) use(&$m){ $m['_'.$k]=[$l,'',$closed]; };
    $reports=function() use($add,$head){ $head('rep',__('Reports', 'ld-pro-dashboard')); $add('rep_courses',__('Course Report', 'ld-pro-dashboard'),'book'); $add('rep_users',__('User Report', 'ld-pro-dashboard'),'users'); $add('rep_groups',__('Group Report', 'ld-pro-dashboard'),'layers'); $add('rep_activity',__('Activity', 'ld-pro-dashboard'),'activity'); $add('rep_progress',__('Progress Charts', 'ld-pro-dashboard'),'pie'); $add('rep_export',__('Export', 'ld-pro-dashboard'),'download'); };
    $review=function() use($add,$head){ $head('rev',__('Review', 'ld-pro-dashboard')); if(post_type_exists('sfwd-assignment')) $add('assign',__('Assignments', 'ld-pro-dashboard'),'clipboard'); if(post_type_exists('sfwd-essays')) $add('essays',__('Essays', 'ld-pro-dashboard'),'edit'); $add('quizzes',__('Quiz Results', 'ld-pro-dashboard'),'file'); };
    if($role==='admin'){
        $add('dashboard',__('Dashboard', 'ld-pro-dashboard'),'home'); $reports();
        $head('content',__('Learning content', 'ld-pro-dashboard')); foreach(lddash_ct_types() as $k=>$t) $add($k,$t['ls'],$t['icon']);
        $head('people',__('People', 'ld-pro-dashboard')); $add('groups',__('Groups', 'ld-pro-dashboard'),'layers'); $add('students',__('Learners', 'ld-pro-dashboard'),'users'); $add('leaders',__('Group Leaders', 'ld-pro-dashboard'),'shield');
        $review();
        $head('shop',__('Memberships & sales', 'ld-pro-dashboard')); $add('memberships',__('Membership Plans', 'ld-pro-dashboard'),'card'); $add('members',__('Subscriptions', 'ld-pro-dashboard'),'key');
        if(lddash_pt_find(['sfwd-transactions'])) $add('orders',__('LearnDash Orders', 'ld-pro-dashboard'),'file'); if(lddash_pt_find(['sfwd-coupon','ld-coupon','sfwd-coupons'])) $add('coupons',__('Coupons', 'ld-pro-dashboard'),'tag');
        if(class_exists('WooCommerce')) { $head('woo',__('WooCommerce', 'ld-pro-dashboard')); $add('woo_orders',__('Orders', 'ld-pro-dashboard'),'shopping-bag'); $add('woo_subscriptions',__('Subscriptions', 'ld-pro-dashboard'),'refresh-cw'); }
        $tx=lddash_taxonomies(); if($tx){ $head('tax',__('Taxonomies', 'ld-pro-dashboard'),true); foreach($tx as $n=>$o) $add('tax__'.$n,$o->labels->name,'tag'); }
        $head('me',__('My account', 'ld-pro-dashboard')); $add('achievements',__('Achievements', 'ld-pro-dashboard'),'award'); $add('notifications',__('Notifications', 'ld-pro-dashboard'),'bell'); $add('mylearning',__('My Learning', 'ld-pro-dashboard'),'play'); $add('profile',__('My Profile', 'ld-pro-dashboard'),'user');
    } elseif($role==='leader'){
        $add('dashboard',__('Dashboard', 'ld-pro-dashboard'),'home'); $reports();
        if(lddash_can_content()){ $head('content',__('Learning content', 'ld-pro-dashboard')); foreach(lddash_ct_types() as $k=>$t){ if(in_array($k,['courses','lessons','topics','quizmgr'],true)) $add($k,$t['ls'],$t['icon']); } }
        $head('people',__('People', 'ld-pro-dashboard')); $add('groups',__('My Groups', 'ld-pro-dashboard'),'layers'); $add('students',__('Learners', 'ld-pro-dashboard'),'users');
        $review();
        if(class_exists('WooCommerce')) { $head('woo',__('WooCommerce', 'ld-pro-dashboard')); $add('woo_orders',__('Orders', 'ld-pro-dashboard'),'shopping-bag'); $add('woo_subscriptions',__('Subscriptions', 'ld-pro-dashboard'),'refresh-cw'); }
        $head('me',__('My account', 'ld-pro-dashboard')); $add('achievements',__('Achievements', 'ld-pro-dashboard'),'award'); $add('mymembership',__('Membership', 'ld-pro-dashboard'),'card'); $add('notifications',__('Notifications', 'ld-pro-dashboard'),'bell'); $add('mylearning',__('My Learning', 'ld-pro-dashboard'),'play');
        // The leader's own learning, same pages as a student (each shows only the leader's own data).
        $add('mycourses',__('My Courses', 'ld-pro-dashboard'),'book'); $add('myprogress',__('My Progress', 'ld-pro-dashboard'),'pie'); $add('myquizzes',__('Quiz Results', 'ld-pro-dashboard'),'file'); $add('certificates',__('Certificates', 'ld-pro-dashboard'),'award'); $add('mygroups',__('Groups I belong to', 'ld-pro-dashboard'),'layers');
        $add('profile',__('My Profile', 'ld-pro-dashboard'),'user');
    } else {
        $add('dashboard',__('Dashboard', 'ld-pro-dashboard'),'home'); $add('achievements',__('Achievements', 'ld-pro-dashboard'),'award'); $add('mycourses',__('My Courses', 'ld-pro-dashboard'),'book'); $add('myprogress',__('My Progress', 'ld-pro-dashboard'),'pie'); $add('myquizzes',__('Quiz Results', 'ld-pro-dashboard'),'file'); $add('certificates',__('Certificates', 'ld-pro-dashboard'),'award'); $add('mygroups',__('My Groups', 'ld-pro-dashboard'),'layers');
        $add('mymembership',__('Membership', 'ld-pro-dashboard'),'card'); $add('notifications',__('Notifications', 'ld-pro-dashboard'),'bell'); $add('profile',__('My Profile', 'ld-pro-dashboard'),'user');
        if(class_exists('WooCommerce')) { $head('woo',__('WooCommerce', 'ld-pro-dashboard')); $add('woo_orders',__('Orders', 'ld-pro-dashboard'),'shopping-bag'); $add('woo_subscriptions',__('Subscriptions', 'ld-pro-dashboard'),'refresh-cw'); }
    }
    return $cache[$role]=$m;
}

/**
 * Menu actually shown to a role = full menu minus the tabs switched off in LD Dashboard > Settings > Dashboard Tabs.
 * A parent (heading) that is off hides all of its child tabs; a child that is off hides only itself.
 * Headings with no visible child are dropped. Because lddash_section() checks this menu, hidden tabs cannot be opened by URL/AJAX either.
 */
function lddash_menu($role){
    static $cache=[]; if(isset($cache[$role])) return $cache[$role];
    $full=lddash_menu_full($role); $off=lddash_tabs_off($role);
    if(!$off) return $cache[$role]=$full;
    $out=[]; $pending=null; $skip=false;
    foreach($full as $k=>$m){
        if($k[0]==='_'){ $pending=null; $skip=in_array($k,$off,true); if(!$skip) $pending=[$k,$m]; continue; }
        if($skip||in_array($k,$off,true)) continue;
        if($pending){ $out[$pending[0]]=$pending[1]; $pending=null; }
        $out[$k]=$m;
    }
    return $cache[$role]=$out;
}

/**
 * Router for the AJAX pages: checks the role may open the section and calls the matching lddash_sec_* function.
 * rep_{tab} -> reports, tax__{taxonomy} -> taxonomy terms, anything else -> lddash_sec_{key}.
 */
function lddash_section($sec){
    $role=lddash_role(); $menu=lddash_menu($role); if($sec===''||$sec[0]==='_'||!isset($menu[$sec])) return lddash_empty(__('Not available.', 'ld-pro-dashboard'));
    if(strpos($sec,'rep_')===0) return lddash_sec_rep(substr($sec,4));
    if(strpos($sec,'tax__')===0) return lddash_sec_tax(substr($sec,5));
    $fn='lddash_sec_'.$sec.($sec==='dashboard'?'_'.$role:''); return function_exists($fn)?$fn():lddash_empty(__('Not found.', 'ld-pro-dashboard'));
}

/**
 * ADMIN dashboard: site-wide stats, top courses, completion donut, recent activity and newest users.
 */
function lddash_sec_dashboard_admin(){
    global $wpdb; $t=lddash_tbl();
    $nc=(int)(wp_count_posts('sfwd-courses')->publish??0); $ng=(int)(wp_count_posts('groups')->publish??0);
    $cu=count_users(); $nu=(int)$cu['total_users']; $nl=(int)($cu['avail_roles']['group_leader']??0);
    $nq=new WP_User_Query(['date_query'=>[['after'=>'30 days ago','inclusive'=>true]],'fields'=>'ID','number'=>1,'count_total'=>true]); $new=(int)$nq->get_total();
    $st=$co=$qa=$qp=0; $top=[]; $recent='';
    if($t){
        $st=(int)$wpdb->get_var("SELECT COUNT(*) FROM $t WHERE activity_type='course'");
        $co=(int)$wpdb->get_var("SELECT COUNT(*) FROM $t WHERE activity_type='course' AND activity_status=1");
        $qa=(int)$wpdb->get_var("SELECT COUNT(*) FROM $t WHERE activity_type='quiz'");
        $qp=(int)$wpdb->get_var("SELECT COUNT(*) FROM $t WHERE activity_type='quiz' AND activity_status=1");
        $top=(array)$wpdb->get_results("SELECT post_id, COUNT(*) e, SUM(activity_status=1) d FROM $t WHERE activity_type='course' GROUP BY post_id ORDER BY e DESC LIMIT 6");
        foreach((array)$wpdb->get_results("SELECT user_id,post_id,activity_status,activity_updated FROM $t WHERE activity_type='course' ORDER BY activity_updated DESC LIMIT 8") as $r){
            $recent.='<tr><td>'.esc_html(lddash_uname($r->user_id)).'</td><td>'.esc_html(get_the_title($r->post_id)).'</td><td><span class="ld-pill '.($r->activity_status?'ok':'warn').'">'.($r->activity_status?__('Completed', 'ld-pro-dashboard'):__('In progress', 'ld-pro-dashboard')).'</span></td><td>'.esc_html(lddash_date($r->activity_updated)).'</td></tr>';
        }
    }
    $cr=$st?round($co/$st*100):0; $pr=$qa?round($qp/$qa*100):0;
    $o=lddash_phead(__('Dashboard', 'ld-pro-dashboard'),__('An overview of your entire site at a glance.', 'ld-pro-dashboard'),lddash_btn(__('New course', 'ld-pro-dashboard'),'data-do="modal" data-m="course" data-id="0"','','plus').lddash_btn(__('New group', 'ld-pro-dashboard'),'data-do="modal" data-m="group" data-id="0"','alt','plus').lddash_btn(__('New learner', 'ld-pro-dashboard'),'data-do="modal" data-m="newuser"','ghost','plus'));
    $o.=lddash_overview_block();   // ProPanel-style overview (reports.php)
    $o.='<div class="ld-stats">'.lddash_stat(__('Courses', 'ld-pro-dashboard'),$nc,'book',1).lddash_stat(__('Groups', 'ld-pro-dashboard'),$ng,'layers',2).lddash_stat(__('Total users', 'ld-pro-dashboard'),$nu,'users',3).lddash_stat(__('Group leaders', 'ld-pro-dashboard'),$nl,'shield',4).lddash_stat(__('New users (30d)', 'ld-pro-dashboard'),$new,'plus',5)
        .lddash_stat(__('Course enrolments', 'ld-pro-dashboard'),$st,'play',6).lddash_stat(__('Completions', 'ld-pro-dashboard'),$co,'check',2).lddash_stat(__('Completion rate', 'ld-pro-dashboard'),$cr.'%','trend',1).lddash_stat(__('Quiz attempts', 'ld-pro-dashboard'),$qa,'file',3).lddash_stat(__('Quiz pass rate', 'ld-pro-dashboard'),$pr.'%','award',4).'</div>';
    $max=1; foreach($top as $r){ $max=max($max,(int)$r->e); }
    $bars=''; foreach($top as $r){ $bars.='<div class="ld-hb"><div class="ld-hbl"><span>'.esc_html(get_the_title($r->post_id)).'</span><b>'.(int)$r->e.'</b></div><div class="ld-hbt"><i style="width:'.round($r->e/$max*100).'%"></i><u style="width:'.round($r->d/$max*100).'%"></u></div></div>'; }
    $inp=max(0,100-$cr);
    $o.='<div class="ld-grid2"><div class="ld-card"><h3>' . esc_html__('Top courses', 'ld-pro-dashboard') . ' <small>' . esc_html__('enrolled vs completed', 'ld-pro-dashboard') . '</small></h3>'.($bars?:lddash_empty(__('No data yet.', 'ld-pro-dashboard'))).'</div>'
        .'<div class="ld-card"><h3>' . esc_html__('Completion overview', 'ld-pro-dashboard') . '</h3><div class="ld-donutw"><div class="ld-donut" style="background:conic-gradient(var(--ld-success) 0 '.$cr.'%,var(--ld-primary) '.$cr.'% 100%)"><span>'.$cr.'%</span></div><div class="ld-legend"><div><i style="background:var(--ld-success)"></i> ' . esc_html__('Completed:', 'ld-pro-dashboard') . ' <b>'.$co.'</b></div><div><i style="background:var(--ld-primary)"></i> ' . esc_html__('In progress:', 'ld-pro-dashboard') . ' <b>'.max(0,$st-$co).'</b></div></div></div></div></div>';
    $nu_rows=''; foreach(get_users(['number'=>6,'orderby'=>'registered','order'=>'DESC']) as $u){ $nu_rows.='<div class="ld-li"><img src="'.esc_url(get_avatar_url($u->ID,['size'=>40])).'" alt=""><div><strong>'.esc_html($u->display_name).'</strong><small>'.esc_html($u->user_email).'</small></div><button type="button" class="ld-btn sm ghost" data-do="modal" data-m="user" data-id="'.$u->ID.'">' . esc_html__('View', 'ld-pro-dashboard') . '</button></div>'; }
    $o.='<div class="ld-grid2"><div class="ld-card"><h3>' . esc_html__('Recent activity', 'ld-pro-dashboard') . '</h3>'.($recent?('<div class="ld-tw flat"><table class="ld-t"><thead><tr><th>' . esc_html__('Learner', 'ld-pro-dashboard') . '</th><th>' . esc_html__('Course', 'ld-pro-dashboard') . '</th><th>' . esc_html__('Status', 'ld-pro-dashboard') . '</th><th>' . esc_html__('Updated', 'ld-pro-dashboard') . '</th></tr></thead><tbody>').$recent.'</tbody></table></div>':lddash_empty(__('No activity yet.', 'ld-pro-dashboard'))).'</div>'
        .'<div class="ld-card"><h3>' . esc_html__('Newest users', 'ld-pro-dashboard') . '</h3>'.$nu_rows.'</div></div>';
    return $o;
}

/**
 * GROUP LEADER dashboard: own groups, learner counts, learners who need attention and top performers.
 */
function lddash_sec_dashboard_leader(){
    $groups=[]; $learners=[]; $courses=[]; $needs=[]; $all=[];
    foreach(lddash_leader_groups() as $g){
        $d=lddash_group_data($g); $groups[]=$d; foreach($d['courses'] as $c) $courses[$c]=1;
        foreach($d['members'] as $m){
            $m['group']=$d['title']; $learners[$m['id']]=1; $all[]=$m;
            if($d['courses'] && ($m['avg']<25 || !$m['last'] || $m['last']<time()-14*DAY_IN_SECONDS)) $needs[]=$m;
        }
    }
    $avg=$all?(int)round(array_sum(array_column($all,'avg'))/count($all)):0;
    $seats=[]; foreach($groups as $d){ if(function_exists('lddash_group_seats')&&($s=lddash_group_seats($d['id']))) $seats[$d['id']]=$s; }   // seats bought / left
    $o=lddash_phead(__('Dashboard', 'ld-pro-dashboard'),__('An overview of your groups and learners.', 'ld-pro-dashboard'),lddash_btn(__('New learner', 'ld-pro-dashboard'),'data-do="modal" data-m="newuser"','','plus'));
    $o.=lddash_overview_block();   // ProPanel-style overview (reports.php)
    $o.='<div class="ld-stats">'.lddash_stat(__('My groups', 'ld-pro-dashboard'),count($groups),'layers',1).lddash_stat(__('Learners', 'ld-pro-dashboard'),count($learners),'users',2).lddash_stat(__('Courses', 'ld-pro-dashboard'),count($courses),'book',3).lddash_stat(__('Avg progress', 'ld-pro-dashboard'),$avg.'%','trend',4).lddash_stat(__('Need attention', 'ld-pro-dashboard'),count($needs),'alert',6)
        .(function_exists('lddash_group_seats')?lddash_stat(__('Seats bought', 'ld-pro-dashboard'),$seats?lddash_seat_sum($seats,'total'):'—','key',5).lddash_stat(__('Seats left', 'ld-pro-dashboard'),$seats?lddash_seat_sum($seats,'left'):'—','check',2):'').'</div>';
    $gc=''; foreach($groups as $d){ $gc.='<div class="ld-li"><div class="ld-gi">'.lddash_icon('layers',20).'</div><div style="flex:1"><strong>'.esc_html($d['title']).'</strong><small>'.esc_html(sprintf(_n('%d learner','%d learners',count($d['members']), 'ld-pro-dashboard'),count($d['members'])).' · '.sprintf(_n('%d course','%d courses',count($d['courses']), 'ld-pro-dashboard'),count($d['courses'])).(isset($seats[$d['id']])?' · '.lddash_seat_text($seats[$d['id']]):'')).'</small>'.lddash_bar($d['avg']).'</div>'.(isset($seats[$d['id']])?lddash_seat_pill($seats[$d['id']]):'').'<button type="button" class="ld-btn sm" data-do="modal" data-m="group" data-id="'.$d['id'].'">' . esc_html__('Manage', 'ld-pro-dashboard') . '</button></div>'; }
    $nl=''; foreach(array_slice($needs,0,8) as $m){ $nl.='<div class="ld-li"><div style="flex:1"><strong>'.esc_html($m['name']).'</strong><small>'.esc_html(sprintf(__('%1$s · last active %2$s', 'ld-pro-dashboard'),$m['group'],lddash_date($m['last']))).'</small></div><span class="ld-pill bad">'.$m['avg'].'%</span><button type="button" class="ld-btn sm ghost" data-do="modal" data-m="user" data-id="'.$m['id'].'">' . esc_html__('View', 'ld-pro-dashboard') . '</button></div>'; }
    usort($all,function($a,$b){ return $b['avg']<=>$a['avg']; });
    $tl=''; foreach(array_slice($all,0,5) as $m){ $tl.='<div class="ld-li"><div style="flex:1"><strong>'.esc_html($m['name']).'</strong><small>'.esc_html($m['group']).'</small></div><span class="ld-pill ok">'.$m['avg'].'%</span></div>'; }
    return $o.'<div class="ld-grid2"><div class="ld-card"><h3>' . esc_html__('My groups', 'ld-pro-dashboard') . '</h3>'.($gc?:lddash_empty(__('No groups assigned yet.', 'ld-pro-dashboard'))).'</div><div class="ld-card"><h3>' . esc_html__('Need attention', 'ld-pro-dashboard') . ' <small>' . esc_html__('low progress / inactive 14d+', 'ld-pro-dashboard') . '</small></h3>'.($nl?:lddash_empty(__('All learners are on track 🎉', 'ld-pro-dashboard'))).'<h3 style="margin-top:18px">' . esc_html__('Top performers', 'ld-pro-dashboard') . '</h3>'.($tl?:lddash_empty(__('No data yet.', 'ld-pro-dashboard'))).'</div></div>';
}

/**
 * STUDENT dashboard: welcome box, personal stats, continue-learning card, courses and recent quiz results.
 */
function lddash_sec_dashboard_student(){
    $txt = lddash_cfg()['texts'];
    $uid=get_current_user_id(); $s=lddash_user_summary($uid); $cs=lddash_user_courses($uid);
    $o='<div class="ld-hero"><img src="'.esc_url(get_avatar_url($uid,['size'=>120])).'" alt=""><div><h2>'.esc_html(sprintf(__('Welcome back, %s!', 'ld-pro-dashboard'),wp_get_current_user()->display_name)).'</h2><p>'.esc_html($txt['welcome_text']).'</p></div></div>';
    $o.='<div class="ld-stats">'.lddash_stat(__('Enrolled courses', 'ld-pro-dashboard'),$s['courses'],'book',1).lddash_stat(__('In progress', 'ld-pro-dashboard'),$s['prog'],'clock',3).lddash_stat(__('Completed', 'ld-pro-dashboard'),$s['done'],'check',2).lddash_stat(__('Avg progress', 'ld-pro-dashboard'),$s['avg'].'%','trend',4).lddash_stat(__('Quizzes passed', 'ld-pro-dashboard'),$s['passed'].' / '.$s['quizzes'],'file',5).lddash_stat(__('Certificates', 'ld-pro-dashboard'),$s['certs'],'award',6).'</div>';
    $o.=lddash_learner_overview($uid);   // status donut + 30-day activity chart (student.php)
    $cont=null; foreach($cs as $c){ if(!$c['fin'] && (!$cont || $c['pct']>$cont['pct'])) $cont=$c; }
    if($cont) $o.='<div class="ld-card ld-cont"><div><small>' . esc_html__('Continue learning', 'ld-pro-dashboard') . '</small><h3>'.esc_html($cont['title']).'</h3>'.lddash_bar($cont['pct']).'</div><a class="ld-btn" href="'.esc_url($cont['url']).'">'.lddash_icon('play',16).esc_html__('Resume', 'ld-pro-dashboard') . '</a></div>';
    $g=''; foreach(array_slice($cs,0,3) as $c) $g.=lddash_course_card($c);
    $o.='<div class="ld-sh"><h3 class="ld-h">' . esc_html__('My courses', 'ld-pro-dashboard') . '</h3><button type="button" class="ld-btn sm ghost" data-nav="mycourses">' . esc_html__('View all', 'ld-pro-dashboard') . '</button></div>'.($g?'<div class="ld-cgrid">'.$g.'</div>':lddash_empty($txt['empty_courses']));
    return $o.'<h3 class="ld-h">' . esc_html__('Recent quiz results', 'ld-pro-dashboard') . '</h3>'.lddash_quiz_table($uid,5);
}

/**
 * Student page: all enrolled courses with status filter chips.
 */
function lddash_sec_mycourses(){
    $cs=lddash_user_courses(get_current_user_id()); $g=''; foreach($cs as $c) $g.=lddash_course_card($c);
    return lddash_phead(__('My Courses', 'ld-pro-dashboard'),__('All your enrolled courses.', 'ld-pro-dashboard')).'<div class="ld-chips"><button type="button" class="on" data-filter="">' . esc_html__('All', 'ld-pro-dashboard') . '</button><button type="button" data-filter="prog">' . esc_html__('In progress', 'ld-pro-dashboard') . '</button><button type="button" data-filter="done">' . esc_html__('Completed', 'ld-pro-dashboard') . '</button><button type="button" data-filter="new">' . esc_html__('Not started', 'ld-pro-dashboard') . '</button></div>'.($g?'<div class="ld-cgrid">'.$g.'</div>':lddash_empty(__('No courses yet.', 'ld-pro-dashboard')));
}

/**
 * Student page: all personal quiz attempts.
 */
function lddash_sec_myquizzes(){ return lddash_phead(__('Quiz Results', 'ld-pro-dashboard'),__('All your quiz attempts.', 'ld-pro-dashboard')).lddash_quiz_table(get_current_user_id(),200); }

/**
 * Student page: course and quiz certificates with download buttons.
 */
function lddash_sec_certificates(){
    $uid=get_current_user_id(); $o=''; foreach(lddash_user_courses($uid) as $c){ if($c['cert']) $o.='<div class="ld-li"><div class="ld-gi">'.lddash_icon('award',20).'</div><div style="flex:1"><strong>'.esc_html($c['title']).'</strong><small>' . esc_html__('Course certificate', 'ld-pro-dashboard') . '</small></div><a class="ld-btn sm" target="_blank" href="'.esc_url($c['cert']).'">' . esc_html__('Download', 'ld-pro-dashboard') . '</a></div>'; }
    // Courses completed earlier whose access has ended (license expired, removed from the group): the certificate stays available.
    $seen=array_map(function($c){ return (int)$c['id']; },lddash_user_courses($uid));
    foreach(lddash_user_completed_course_ids($uid) as $cid){
        if(in_array($cid,$seen,true)||get_post_status($cid)!=='publish'||!function_exists('learndash_get_course_certificate_link')) continue;
        $cert=learndash_get_course_certificate_link($cid,$uid); if(!$cert) continue;
        $o.='<div class="ld-li"><div class="ld-gi">'.lddash_icon('award',20).'</div><div style="flex:1"><strong>'.esc_html(get_the_title($cid)).'</strong> <span class="ld-chip">'.esc_html__('Access ended', 'ld-pro-dashboard').'</span><small>' . esc_html__('Course certificate', 'ld-pro-dashboard') . '</small></div><a class="ld-btn sm" target="_blank" href="'.esc_url($cert).'">' . esc_html__('Download', 'ld-pro-dashboard') . '</a></div>';
    }
    foreach(lddash_user_quizzes($uid) as $a){ $l=$a['certificate']['certificateLink']??''; if($l) $o.='<div class="ld-li"><div class="ld-gi">'.lddash_icon('award',20).'</div><div style="flex:1"><strong>'.esc_html(get_the_title($a['quiz']??0)).'</strong><small>' . esc_html__('Quiz certificate', 'ld-pro-dashboard') . '</small></div><a class="ld-btn sm" target="_blank" href="'.esc_url($l).'">' . esc_html__('Download', 'ld-pro-dashboard') . '</a></div>'; }
    return lddash_phead(__('Certificates', 'ld-pro-dashboard'),__('Your earned certificates.', 'ld-pro-dashboard')).'<div class="ld-card">'.($o?:lddash_empty(__('No certificates earned yet.', 'ld-pro-dashboard'))).'</div>';
}

/**
 * Student page: groups the user belongs to, their leaders and courses.
 */
function lddash_sec_mygroups(){
    $uid=get_current_user_id(); $o='';
    foreach((array)learndash_get_users_group_ids($uid) as $g){
        $ch=''; foreach(lddash_group_courses($g) as $c) $ch.='<span class="ld-chip">'.esc_html(get_the_title($c)).'</span>';
        $ld=array_map('lddash_uname',lddash_group_leader_ids($g));
        $o.='<div class="ld-card"><h3>'.esc_html(get_the_title($g)).'</h3><small>'.esc_html(sprintf(__('Leader: %s', 'ld-pro-dashboard'),$ld?implode(', ',$ld):'—')).'</small><div style="margin-top:8px">'.($ch?:('<small>' . esc_html__('No courses assigned.', 'ld-pro-dashboard') . '</small>')).'</div></div>';
    }
    $title=lddash_role()==='leader'?__('Groups I belong to', 'ld-pro-dashboard'):__('My Groups', 'ld-pro-dashboard');   // leaders: "My Groups" is the page for the groups they lead
    return lddash_phead($title,__('Groups you are a part of.', 'ld-pro-dashboard')).($o?:lddash_empty(__('You are not in any group.', 'ld-pro-dashboard')));
}

/**
 * Admin/leader page: their own learner view (as if they were a student).
 */
function lddash_sec_mylearning(){ return lddash_phead(__('My Learning', 'ld-pro-dashboard'),__('Your personal learner view.', 'ld-pro-dashboard')).lddash_learner_html(get_current_user_id(),'self'); }

/**
 * Profile page: edit name, email and password (saved through the 'profile_save' AJAX action).
 */
function lddash_sec_profile(){
    $u=wp_get_current_user();
    return lddash_phead(__('My Profile', 'ld-pro-dashboard'),__('Update your account details.', 'ld-pro-dashboard')).'<div class="ld-card" style="max-width:720px"><form class="ld-form" data-do="profile_save"><div class="ld-fg">'
        .lddash_f(__('First name', 'ld-pro-dashboard'),'first_name',$u->first_name).lddash_f(__('Last name', 'ld-pro-dashboard'),'last_name',$u->last_name).lddash_f(__('Display name', 'ld-pro-dashboard'),'display_name',$u->display_name).lddash_f(__('Email', 'ld-pro-dashboard'),'email',$u->user_email,'email')
        .lddash_f(__('New password (optional)', 'ld-pro-dashboard'),'password','','password','autocomplete="new-password"').lddash_f(__('Confirm new password', 'ld-pro-dashboard'),'password2','','password','autocomplete="new-password"')
        .'</div>'.(function_exists('lddash_profile_extra_html')?lddash_profile_extra_html($u->ID):'').'<div class="ld-row"><button class="ld-btn" type="submit">' . esc_html__('Save changes', 'ld-pro-dashboard') . '</button><a class="ld-btn ghost" href="'.esc_url(wp_logout_url(home_url('/'))).'">' . esc_html__('Logout', 'ld-pro-dashboard') . '</a></div></form></div>';
}

/**
 * Groups page: all groups for admin, own groups for leaders. Create, manage and delete.
 */
function lddash_sec_groups(){
    $admin=lddash_is_admin(); $o='';
    foreach(lddash_leader_groups() as $g){
        $lead=array_map('lddash_uname',lddash_group_leader_ids($g));
        $o.='<div class="ld-card ld-gcard" data-s="'.esc_attr(strtolower(get_the_title($g))).'"><div class="ld-gh"><div class="ld-gi">'.lddash_icon('layers',22).'</div><div><h3>'.esc_html(get_the_title($g)).'</h3><small>'.esc_html(sprintf(__('Leader: %s', 'ld-pro-dashboard'),$lead?implode(', ',$lead):'—')).'</small></div></div>'
            .'<div class="ld-mini"><div><b>'.count(lddash_group_users($g)).'</b><span>' . esc_html__('Members', 'ld-pro-dashboard') . '</span></div><div><b>'.count(lddash_group_courses($g)).'</b><span>' . esc_html__('Courses', 'ld-pro-dashboard') . '</span></div></div>'.(function_exists('lddash_seat_mini')?lddash_seat_mini($g):'')
            .'<div class="ld-row"><button type="button" class="ld-btn sm" data-do="modal" data-m="group" data-id="'.$g.'">' . esc_html__('Manage', 'ld-pro-dashboard') . '</button>'
            .($admin?'<button type="button" class="ld-btn sm danger" data-do="delete_group" data-id="'.$g.'" data-confirm="' . esc_attr__('Move group to trash?', 'ld-pro-dashboard') . '">'.lddash_icon('trash',15).'</button>':'').'</div></div>';
    }
    return lddash_phead($admin?__('Groups', 'ld-pro-dashboard'):__('My Groups', 'ld-pro-dashboard'),$admin?__('Manage members, courses, and leaders all in one place.', 'ld-pro-dashboard'):__('Manage learners in your groups.', 'ld-pro-dashboard'),$admin?lddash_btn(__('New group', 'ld-pro-dashboard'),'data-do="modal" data-m="group" data-id="0"','','plus'):'')
        .($o?'<div class="ld-toolbar"><input type="text" class="ld-filter" data-t=".ld-ggrid" placeholder="'.esc_attr__('Filter groups...', 'ld-pro-dashboard').'"></div><div class="ld-ggrid">'.$o.'</div>':lddash_empty(__('No groups found.', 'ld-pro-dashboard')));
}

/**
 * Learners page: shell with the search box; the table itself is loaded by lddash_students_list().
 */
function lddash_sec_students(){
    return lddash_phead(__('Learners', 'ld-pro-dashboard'),lddash_is_admin()?__('All users — search, enroll, groups, progress reset.', 'ld-pro-dashboard'):__('Learners in your groups.', 'ld-pro-dashboard'),lddash_btn(__('New learner', 'ld-pro-dashboard'),'data-do="modal" data-m="newuser"','','plus'))
        .'<div class="ld-card"><div class="ld-toolbar"><input type="text" id="ld-sq" placeholder="'.esc_attr__('Search name / email / username...', 'ld-pro-dashboard').'"></div><div id="ld-sl">'.lddash_students_list('',1).'</div></div>';
}

/**
 * ADMIN page: list of group leaders with group assignment and role removal.
 */
function lddash_sec_leaders(){
    $rows='';
    foreach(get_users(['role'=>'group_leader','orderby'=>'display_name']) as $u){
        $ch=''; foreach((array)learndash_get_administrators_group_ids($u->ID) as $g) $ch.='<span class="ld-chip">'.esc_html(get_the_title($g)).'</span>';
        $rows.='<tr><td><div class="ld-who"><img src="'.esc_url(get_avatar_url($u->ID,['size'=>48])).'" alt=""><div><strong>'.esc_html($u->display_name).'</strong><small>'.esc_html($u->user_email).'</small></div></div></td><td>'.($ch?:'<small>—</small>').'</td><td class="ld-act"><button type="button" class="ld-btn sm" data-do="modal" data-m="leader" data-id="'.$u->ID.'">' . esc_html__('Assign groups', 'ld-pro-dashboard') . '</button><button type="button" class="ld-btn sm danger" data-do="leader_remove" data-user="'.$u->ID.'" data-confirm="' . esc_attr__('Remove Leader role?', 'ld-pro-dashboard') . '">' . esc_html__('Remove role', 'ld-pro-dashboard') . '</button></td></tr>';
    }
    return lddash_phead(__('Group Leaders', 'ld-pro-dashboard'),__('Create leaders and assign groups.', 'ld-pro-dashboard'),lddash_btn(__('Add existing user', 'ld-pro-dashboard'),'data-do="modal" data-m="addleader"','','plus').lddash_btn(__('New leader account', 'ld-pro-dashboard'),'data-do="modal" data-m="newuser" data-role="group_leader"','alt','plus'))
        .'<div class="ld-card">'.($rows?('<div class="ld-tw flat"><table class="ld-t"><thead><tr><th>' . esc_html__('Leader', 'ld-pro-dashboard') . '</th><th>' . esc_html__('Groups', 'ld-pro-dashboard') . '</th><th></th></tr></thead><tbody>').$rows.'</tbody></table></div>':lddash_empty(__('No group leaders yet.', 'ld-pro-dashboard'))).'</div>';
}

/**
 * Admin/leader page: latest 100 quiz attempts and CSV export button.
 */
function lddash_sec_quizzes(){
    $uids=lddash_is_admin()?null:lddash_scope_ids(); $rows='';
    foreach(lddash_quiz_rows(100,$uids) as $r){
        $rows.='<tr><td>'.esc_html(lddash_uname($r->user_id)).'</td><td>'.esc_html(get_the_title($r->post_id)).'</td><td>'.esc_html($r->course_id?get_the_title($r->course_id):'—').'</td><td>'.($r->score!==null?(int)$r->score.' / '.(int)$r->cnt:'—').'</td><td>'.($r->pct!==null?round($r->pct).'%':'—').'</td><td><span class="ld-pill '.($r->activity_status?'ok':'bad').'">'.($r->activity_status?__('Passed', 'ld-pro-dashboard'):__('Failed', 'ld-pro-dashboard')).'</span></td><td>'.esc_html(lddash_date($r->activity_updated)).'</td><td class="ld-act">'.lddash_quiz_view_btn($r->user_id,$r->post_id,(int)$r->ref,(int)($r->activity_completed?:$r->activity_updated)).'</td></tr>';
    }
    return lddash_phead(__('Quiz Results', 'ld-pro-dashboard'),__('Latest 100 attempts.', 'ld-pro-dashboard'),lddash_export_btns('data-do="csv" data-scope="quizzes"'))
        .'<div class="ld-card">'.($rows?('<div class="ld-tw flat"><table class="ld-t"><thead><tr><th>' . esc_html__('Learner', 'ld-pro-dashboard') . '</th><th>' . esc_html__('Quiz', 'ld-pro-dashboard') . '</th><th>' . esc_html__('Course', 'ld-pro-dashboard') . '</th><th>' . esc_html__('Score', 'ld-pro-dashboard') . '</th><th>%</th><th>' . esc_html__('Result', 'ld-pro-dashboard') . '</th><th>' . esc_html__('Date', 'ld-pro-dashboard') . '</th><th></th></tr></thead><tbody>').$rows.'</tbody></table></div>':lddash_empty(__('No quiz attempts yet.', 'ld-pro-dashboard'))).'</div>';
}
