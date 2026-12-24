<?php
/**
 * Frontend - memberships: manage the existing "Membership Plan" post type from the dashboard, subscriptions (who has which plan),
 * company plans with employee seat limits, seat requests (admin approval) and automatic expiry.
 *
 * The post type (ld_membership_plan) and its meta keys (_lddash_*) are NOT changed - this module only reads / writes them.
 * Access is granted with normal LearnDash functions (course enrolment, or a LearnDash group for company plans), so nothing in LearnDash core is touched.
 * Payments / checkout are not part of this phase: admin activates a plan manually (or approves a member's request).
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit; // Exit if accessed directly.
}

/* =====================================================================
 * Database
 * ===================================================================== */

/** Subscriptions table name. */
function lddash_mt(){ global $wpdb; return $wpdb->prefix.'lddash_memberships'; }

/** Seat requests table name. */
function lddash_srt(){ global $wpdb; return $wpdb->prefix.'lddash_seat_requests'; }

/** Creates both tables once (runs again only when the version changes). */
add_action('init',function(){
    if(get_option('lddash_db_ver_mem')==='2.6') return;
    global $wpdb; require_once ABSPATH.'wp-admin/includes/upgrade.php'; $cc=$wpdb->get_charset_collate(); $t=lddash_mt(); $r=lddash_srt();
    dbDelta("CREATE TABLE $t (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  user_id bigint(20) unsigned NOT NULL,
  plan_id bigint(20) unsigned NOT NULL,
  status varchar(20) NOT NULL DEFAULT 'pending',
  billing varchar(12) NOT NULL DEFAULT 'manual',
  seats int(10) unsigned NOT NULL DEFAULT 0,
  group_id bigint(20) unsigned NOT NULL DEFAULT 0,
  courses longtext NULL,
  started int(10) unsigned NOT NULL DEFAULT 0,
  expires int(10) unsigned NOT NULL DEFAULT 0,
  reminded tinyint(1) NOT NULL DEFAULT 0,
  note varchar(255) NOT NULL DEFAULT '',
  created int(10) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY  (id),
  KEY user_id (user_id),
  KEY plan_id (plan_id),
  KEY status (status)
) $cc;");
    dbDelta("CREATE TABLE $r (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  mem_id bigint(20) unsigned NOT NULL,
  user_id bigint(20) unsigned NOT NULL,
  seats int(10) unsigned NOT NULL DEFAULT 1,
  message varchar(255) NOT NULL DEFAULT '',
  status varchar(12) NOT NULL DEFAULT 'pending',
  created int(10) unsigned NOT NULL DEFAULT 0,
  resolved int(10) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY  (id),
  KEY mem_id (mem_id),
  KEY status (status)
) $cc;");
    update_option('lddash_db_ver_mem','2.6');
},6);

/** Runs a SELECT on our tables without printing DB errors (returns [] when the table is missing). */
function lddash_mem_query($sql,$args=[]){
    global $wpdb; $wpdb->suppress_errors(true);
    $r=(array)$wpdb->get_results($args?$wpdb->prepare($sql,$args):$sql); $wpdb->suppress_errors(false); return $r;
}

/* =====================================================================
 * Plans (reads the existing ld_membership_plan post type)
 * ===================================================================== */

/** Everything about one plan as an array (null if the post is not a plan). */
function lddash_plan_data($pid){
    $p=get_post($pid); if(!$p||$p->post_type!=='ld_membership_plan') return null;
    $g=function($k,$d='') use($pid){ $v=get_post_meta($pid,'_lddash_'.$k,true); return ($v===''||$v===false)?$d:$v; };
    $terms=get_the_terms($pid,'ld_plan_type'); $has=($terms&&!is_wp_error($terms));
    return ['id'=>(int)$pid,'title'=>$p->post_title,'status'=>$p->post_status,'desc'=>$p->post_excerpt?:wp_trim_words(wp_strip_all_tags($p->post_content),28),
        'type'=>$has?$terms[0]->slug:'','type_name'=>$has?$terms[0]->name:__('Membership', 'ld-pro-dashboard'),'type_id'=>$has?(int)$terms[0]->term_id:0,
        'billing'=>$g('billing_type','recurring'),'currency'=>$g('currency','USD'),'monthly'=>$g('monthly_price'),'yearly'=>$g('yearly_price'),'once'=>$g('one_time_price'),
        'access'=>$g('course_access','all'),'courses'=>array_map('intval',(array)get_post_meta($pid,'_lddash_course_ids',true)),
        'seats'=>(int)$g('included_seats',0),'extra'=>$g('additional_seat_price'),'days'=>(int)$g('access_days',0),'button'=>$g('button_label',__('Choose Plan', 'ld-pro-dashboard')),'cta'=>$g('cta_url')];
}

/** Plans as arrays (default: published only), in menu order. */
function lddash_plans($statuses=['publish']){
    $o=[]; foreach(get_posts(['post_type'=>'ld_membership_plan','post_status'=>$statuses,'numberposts'=>-1,'orderby'=>['menu_order'=>'ASC','date'=>'DESC']]) as $p){ $d=lddash_plan_data($p->ID); if($d) $o[]=$d; } return $o;
}

/** Course IDs a plan gives access to (all published courses, or the selected ones). */
function lddash_plan_courses($plan){
    $pub=array_map('intval',get_posts(['post_type'=>'sfwd-courses','post_status'=>'publish','numberposts'=>-1,'fields'=>'ids']));
    if($plan['access']!=='selected') return $pub;
    return array_values(array_intersect(array_map('intval',$plan['courses']),$pub));
}

/** "USD 49.00" */
function lddash_money($cur,$v){ return trim($cur.' '.number_format_i18n((float)$v,2)); }

/** Price lines of a plan, e.g. ["USD 10.00 / month","USD 100.00 / year"]. */
function lddash_plan_prices($plan){
    $o=[]; $c=$plan['currency'];
    if($plan['billing']==='one_time'){ if(is_numeric($plan['once'])) $o[]=sprintf(__('%s one-time', 'ld-pro-dashboard'),lddash_money($c,$plan['once'])); }
    else { if(is_numeric($plan['monthly'])) $o[]=sprintf(__('%s / month', 'ld-pro-dashboard'),lddash_money($c,$plan['monthly'])); if(is_numeric($plan['yearly'])) $o[]=sprintf(__('%s / year', 'ld-pro-dashboard'),lddash_money($c,$plan['yearly'])); }
    return $o;
}

/** Billing choices that make sense for a plan: [value => label]. */
function lddash_plan_billing_opts($plan){
    if($plan['billing']==='one_time') return ['one_time'=>__('One-time (lifetime)', 'ld-pro-dashboard')];
    $o=[]; if(is_numeric($plan['monthly'])||!is_numeric($plan['yearly'])) $o['monthly']=__('Monthly', 'ld-pro-dashboard'); if(is_numeric($plan['yearly'])) $o['yearly']=__('Yearly', 'ld-pro-dashboard'); return $o;
}

/** Access length in days for a plan + billing (0 = no end date). */
function lddash_plan_days($plan,$billing){ if($plan['days']>0) return (int)$plan['days']; return $billing==='yearly'?365:($billing==='monthly'?30:0); }

/** Status pill. */
function lddash_mem_pill($st){ $c=['active'=>'ok','pending'=>'warn','expired'=>'bad','cancelled'=>'mut'][$st]??'mut'; return '<span class="ld-pill '.$c.'">'.esc_html(ucfirst($st)).'</span>'; }

/* =====================================================================
 * Subscriptions
 * ===================================================================== */

/** One subscription row (object) or null. */
function lddash_mem_row($id){ $r=lddash_mem_query('SELECT * FROM '.lddash_mt().' WHERE id=%d',[(int)$id]); return $r?$r[0]:null; }

/** Subscriptions of one user, newest first. */
function lddash_user_mems($uid){ return lddash_mem_query('SELECT * FROM '.lddash_mt().' WHERE user_id=%d ORDER BY id DESC',[(int)$uid]); }

/** Course IDs still granted to a user by their other active subscriptions (used before removing access). */
function lddash_mem_covered($uid,$exclude=0){
    $keep=[]; foreach(lddash_mem_query('SELECT courses FROM '.lddash_mt().' WHERE user_id=%d AND status=%s AND id<>%d',[(int)$uid,'active',(int)$exclude]) as $r){ $keep=array_merge($keep,(array)json_decode((string)$r->courses,true)); }
    return array_map('intval',$keep);
}

/** Clears the cached enrolled-user lists + overview cache for these courses. */
function lddash_mem_flush($courses,$uid=0){ foreach((array)$courses as $c) delete_transient('lddash_cu_'.(int)$c); if($uid) delete_transient('lddash_ov_'.(int)$uid); }

/** Sends an in-dashboard notification when the notifications module is loaded. */
function lddash_mem_note($uid,$title,$msg=''){ if(function_exists('lddash_notify')) lddash_notify($uid,$title,$msg,'member'); }

/** Creates a subscription. $o: billing, seats, days, status (pending|active), note. Returns the new ID or WP_Error. */
function lddash_mem_create($uid,$plan_id,$o=[]){
    global $wpdb; $plan=lddash_plan_data($plan_id); if(!$plan) return new WP_Error('plan',__('Plan not found.', 'ld-pro-dashboard'));
    $bil=in_array($o['billing']??'',['monthly','yearly','one_time'],true)?$o['billing']:($plan['billing']==='one_time'?'one_time':'monthly');
    $seats=(isset($o['seats'])&&$o['seats']!=='')?absint($o['seats']):($plan['type']==='company-access'?$plan['seats']:0);
    $wpdb->suppress_errors(true);
    $ok=$wpdb->insert(lddash_mt(),['user_id'=>(int)$uid,'plan_id'=>(int)$plan_id,'status'=>'pending','billing'=>$bil,'seats'=>$seats,'courses'=>'[]','note'=>mb_substr((string)($o['note']??''),0,250),'created'=>time()]);
    $wpdb->suppress_errors(false); if(!$ok) return new WP_Error('db',__('Could not save the subscription (database table missing?).', 'ld-pro-dashboard'));
    $id=(int)$wpdb->insert_id;
    if(($o['status']??'pending')==='active'){ $days=(isset($o['days'])&&$o['days']!=='')?absint($o['days']):null; $r=lddash_mem_activate($id,$days); if(is_wp_error($r)) return $r; }
    return $id;
}

/** Activates a subscription: enrols the member (or creates / fills the company group) and sets the end date. */
function lddash_mem_activate($id,$days=null){
    global $wpdb; $r=lddash_mem_row($id); if(!$r) return new WP_Error('mem',__('Subscription not found.', 'ld-pro-dashboard')); $plan=lddash_plan_data($r->plan_id); if(!$plan) return new WP_Error('plan',__('The plan of this subscription no longer exists.', 'ld-pro-dashboard'));
    $u=get_userdata($r->user_id); if(!$u) return new WP_Error('user',__('User not found.', 'ld-pro-dashboard')); $courses=lddash_plan_courses($plan); $gid=(int)$r->group_id;
    if($days===null) $days=lddash_plan_days($plan,$r->billing);
    if($plan['type']==='company-access'){
        if(!in_array('group_leader',(array)$u->roles,true)) $u->add_role('group_leader');
        if(!$gid||get_post_type($gid)!=='groups'){ $gid=(int)wp_insert_post(['post_type'=>'groups','post_title'=>wp_slash(sprintf(__('Company: %s', 'ld-pro-dashboard'),$u->display_name)),'post_status'=>'publish','post_author'=>get_current_user_id()?:1],true); if(!$gid) return new WP_Error('group',__('Could not create the company group.', 'ld-pro-dashboard')); }
        if(function_exists('ld_update_leader_group_access')) ld_update_leader_group_access($u->ID,$gid,false);
        if(function_exists('learndash_set_group_enrolled_courses')) learndash_set_group_enrolled_courses($gid,$courses);
    } else { foreach($courses as $c) ld_update_course_access($u->ID,$c,false); }
    $now=time(); $wpdb->update(lddash_mt(),['status'=>'active','group_id'=>$gid,'courses'=>wp_json_encode($courses),'started'=>$r->started?:$now,'expires'=>$days>0?$now+$days*DAY_IN_SECONDS:0,'reminded'=>0],['id'=>(int)$id]);
    lddash_mem_flush($courses,$u->ID); lddash_mem_note($u->ID,__('Your membership is active', 'ld-pro-dashboard'),$plan['title']);
    return true;
}

/** Ends a subscription (cancelled / expired): removes the access it granted, unless another active subscription still gives it. */
function lddash_mem_end($id,$status='cancelled'){
    global $wpdb; $r=lddash_mem_row($id); if(!$r) return false; $courses=array_map('intval',(array)json_decode((string)$r->courses,true));
    if($r->status==='active'){
        if((int)$r->group_id&&function_exists('learndash_set_group_enrolled_courses')) learndash_set_group_enrolled_courses((int)$r->group_id,[]);
        else { $keep=lddash_mem_covered($r->user_id,$id); foreach($courses as $c){ if(!in_array($c,$keep,true)) ld_update_course_access((int)$r->user_id,$c,true); } }
    }
    $wpdb->update(lddash_mt(),['status'=>$status],['id'=>(int)$id]); lddash_mem_flush($courses,$r->user_id);
    $p=lddash_plan_data($r->plan_id); lddash_mem_note($r->user_id,$status==='expired'?__('Your membership expired', 'ld-pro-dashboard'):__('Your membership was cancelled', 'ld-pro-dashboard'),$p?$p['title']:'');
    return true;
}

/** Daily: expire finished subscriptions and remind members 7 days before the end. */
add_action('init',function(){ if(!wp_next_scheduled('lddash_mem_cron')) wp_schedule_event(time()+300,'daily','lddash_mem_cron'); });
add_action('lddash_mem_cron',function(){
    global $wpdb; $now=time(); $t=lddash_mt();
    foreach(lddash_mem_query("SELECT id FROM $t WHERE status='active' AND expires>0 AND expires<%d",[$now]) as $r) lddash_mem_end($r->id,'expired');
    foreach(lddash_mem_query("SELECT * FROM $t WHERE status='active' AND expires>%d AND expires<%d AND reminded=0",[$now,$now+7*DAY_IN_SECONDS]) as $r){
        $p=lddash_plan_data($r->plan_id); lddash_mem_note($r->user_id,__('Your membership ends soon', 'ld-pro-dashboard'),($p?$p['title'].' · ':'').sprintf(__('ends on %s', 'ld-pro-dashboard'),lddash_date($r->expires))); $wpdb->update($t,['reminded'=>1],['id'=>(int)$r->id]);
    }
});

/** Plans that include "all courses" automatically get every newly published course. */
add_action('transition_post_status',function($new,$old,$post){
    if($post->post_type!=='sfwd-courses'||$new!=='publish'||$old==='publish') return; global $wpdb; $cid=(int)$post->ID;
    foreach(lddash_mem_query("SELECT * FROM ".lddash_mt()." WHERE status='active'") as $r){
        $plan=lddash_plan_data($r->plan_id); if(!$plan||$plan['access']==='selected') continue;
        $cur=array_map('intval',(array)json_decode((string)$r->courses,true)); if(in_array($cid,$cur,true)) continue; $cur[]=$cid;
        if((int)$r->group_id&&function_exists('learndash_set_group_enrolled_courses')) learndash_set_group_enrolled_courses((int)$r->group_id,$cur); else ld_update_course_access((int)$r->user_id,$cid,false);
        $wpdb->update(lddash_mt(),['courses'=>wp_json_encode($cur)],['id'=>(int)$r->id]);
    }
},10,3);

/* =====================================================================
 * Company seats
 * ===================================================================== */

/** Active company subscription that owns this group (null if none). */
function lddash_mem_for_group($gid){ $r=lddash_mem_query("SELECT * FROM ".lddash_mt()." WHERE group_id=%d AND status='active' ORDER BY id DESC LIMIT 1",[(int)$gid]); return $r?$r[0]:null; }

/** Employee seats used in a group (group leaders do not count). */
function lddash_seat_used($gid){ return count(array_diff(lddash_group_users($gid),lddash_group_leader_ids($gid))); }

/** Seats still free in a company group. null = no limit (admin, normal group, or a plan with 0 seats). */
function lddash_seat_left($gid){
    if(lddash_is_admin()) return null;
    // Same seat total the seat boxes show: membership plan, admin total, Groups Plus or WooCommerce purchases.
    if(function_exists('lddash_group_seats')){ $st=lddash_group_seats($gid); return $st?(int)$st['left']:null; }
    $r=lddash_mem_for_group($gid); if(!$r||(int)$r->seats<1) return null;
    return max(0,(int)$r->seats-lddash_seat_used($gid));
}

/** Pending seat requests (all, or of one subscription). */
function lddash_seat_requests($mem=0,$status='pending'){
    return lddash_mem_query('SELECT * FROM '.lddash_srt().' WHERE status=%s'.($mem?' AND mem_id=%d':'').' ORDER BY id DESC',$mem?[$status,(int)$mem]:[$status]);
}

/* =====================================================================
 * Pages
 * ===================================================================== */

/** Plan card used on the member page. */
function lddash_plan_card($plan,$mine=false){
    $pr=lddash_plan_prices($plan); $facts=[]; $n=count(lddash_plan_courses($plan));
    $facts[]=$plan['access']==='selected'?sprintf(_n('%d selected course','%d selected courses',$n, 'ld-pro-dashboard'),$n):__('All published courses', 'ld-pro-dashboard'); if($plan['access']!=='selected') $facts[]=__('Future courses included', 'ld-pro-dashboard');
    if($plan['type']==='company-access'&&$plan['seats']) $facts[]=$plan['seats'].' employee seats included'; if($plan['type']==='company-access'&&is_numeric($plan['extra'])&&(float)$plan['extra']>0) $facts[]=lddash_money($plan['currency'],$plan['extra']).' per extra seat';
    $f=''; foreach($facts as $x) $f.='<li>'.esc_html($x).'</li>';
    $act='';
    if(!$mine){
        $bo=lddash_plan_billing_opts($plan);
        if($plan['cta']) $act='<a class="ld-btn" target="_blank" href="'.esc_url($plan['cta']).'">'.esc_html($plan['button']).'</a>';
        $act.='<div class="ld-inline ld-row" style="margin-top:8px">'.(count($bo)>1?lddash_fs(__('Billing', 'ld-pro-dashboard'),'billing',$bo):'<input type="hidden" name="billing" value="'.esc_attr(key($bo)).'">').lddash_btn(__('Request this plan', 'ld-pro-dashboard'),'data-do="plan_request" data-plan="'.$plan['id'].'"',$plan['cta']?'ghost sm':'sm','send').'</div>';
    }
    return '<div class="ld-card ld-plan"><span class="ld-chip">'.esc_html($plan['type_name']).'</span><h3>'.esc_html($plan['title']).'</h3>'.($plan['desc']?'<p class="ld-muted">'.esc_html($plan['desc']).'</p>':'')
        .'<div class="ld-pprice">'.($pr?esc_html(implode(' · ',$pr)):('<small>' . esc_html__('Price on request', 'ld-pro-dashboard') . '</small>')).'</div><ul class="ld-pfacts">'.$f.'</ul>'.$act.'</div>';
}

/** Membership page for group leaders and learners: own subscriptions, company seats, plan list. */
function lddash_sec_mymembership(){
    $uid=get_current_user_id(); $mems=lddash_user_mems($uid); $cards=''; $have=[];
    foreach($mems as $m){
        $plan=lddash_plan_data($m->plan_id); if(!$plan) continue; if(in_array($m->status,['active','pending'],true)) $have[]=(int)$m->plan_id;
        $left=$m->expires?(int)ceil(($m->expires-time())/DAY_IN_SECONDS):null; $seat='';
        if($m->status==='active'&&(int)$m->group_id){
            $used=lddash_seat_used($m->group_id); $tot=(int)$m->seats; $pct=$tot?min(100,(int)round($used/$tot*100)):0;
            $seat='<div class="ld-seat"><div class="ld-hbl"><span>'.lddash_icon('users',15).' '.esc_html__('Employee seats', 'ld-pro-dashboard').'</span><b>'.$used.' / '.($tot?$tot:'∞').'</b></div>'.($tot?'<div class="ld-hbt"><i style="width:'.$pct.'%;background:'.($pct>=100?'var(--ld-danger)':'var(--ld-primary)').'"></i></div>':'')
                .'<div class="ld-row"><button type="button" class="ld-btn sm" data-do="modal" data-m="group" data-id="'.(int)$m->group_id.'">'.lddash_icon('users',15).esc_html__('Manage employees', 'ld-pro-dashboard') . '</button></div>';
            $pend=lddash_seat_requests($m->id); foreach($pend as $q) $seat.='<small class="ld-muted">' . esc_html(sprintf(_n('Seat request pending: +%1$d seat · %2$s','Seat request pending: +%1$d seats · %2$s',(int)$q->seats, 'ld-pro-dashboard'),(int)$q->seats,lddash_date($q->created))).'</small>';
            $seat.='<div class="ld-inline ld-row"><label class="ld-f"><span>' . esc_html__('Need more seats?', 'ld-pro-dashboard') . '</span><input type="number" name="seats" min="1" max="1000" value="5"></label><label class="ld-f"><span>' . esc_html__('Note (optional)', 'ld-pro-dashboard') . '</span><input type="text" name="message" maxlength="200" placeholder="' . esc_attr__('e.g. new team joining', 'ld-pro-dashboard') . '"></label>'.lddash_btn(__('Request seats', 'ld-pro-dashboard'),'data-do="seat_request" data-mem="'.(int)$m->id.'"','sm','send').'</div></div>';
        }
        $cards.='<div class="ld-card ld-plan ld-mine"><div class="ld-sh"><span class="ld-chip">'.esc_html($plan['type_name']).'</span>'.lddash_mem_pill($m->status).'</div><h3>'.esc_html($plan['title']).'</h3>'
            .'<div class="ld-mini"><div><b>'.esc_html($m->started?lddash_date($m->started):'—').'</b><span>' . esc_html__('Started', 'ld-pro-dashboard') . '</span></div><div><b>'.esc_html($m->expires?lddash_date($m->expires):__('Lifetime', 'ld-pro-dashboard')).'</b><span>' . esc_html__('Ends', 'ld-pro-dashboard') . '</span></div><div><b>'.($left===null?'∞':max(0,$left)).'</b><span>' . esc_html__('Days left', 'ld-pro-dashboard') . '</span></div></div>'
            .($m->status==='pending'?('<p class="ld-muted">' . esc_html__('Waiting for approval by the administrator.', 'ld-pro-dashboard') . '</p>'):'').$seat.'</div>';
    }
    $plans=''; foreach(lddash_plans() as $p){ if(in_array($p['id'],$have,true)) continue; $plans.=lddash_plan_card($p); }
    return lddash_phead(__('Membership', 'ld-pro-dashboard'),__('Your plan, access dates and team seats.', 'ld-pro-dashboard'))
        .($cards?'<div class="ld-grid2">'.$cards.'</div>':lddash_empty(__('You do not have a membership yet.', 'ld-pro-dashboard')))
        .'<h3 class="ld-h">' . esc_html__('Available plans', 'ld-pro-dashboard') . '</h3>'.($plans?'<div class="ld-pgrid ld-plans">'.$plans.('</div><small class="ld-muted">' . esc_html__('Payments are handled by the administrator — send a request and you will be notified when the plan is active.', 'ld-pro-dashboard') . '</small>'):lddash_empty(__('No other plans are available right now.', 'ld-pro-dashboard')));
}

/** Admin page: Membership Plans (list + new / edit / trash). */
function lddash_sec_memberships(){
    if(!lddash_is_admin()) return lddash_empty(__('Not available.', 'ld-pro-dashboard'));
    $cnt=[]; foreach(lddash_mem_query("SELECT plan_id,COUNT(*) n FROM ".lddash_mt()." WHERE status='active' GROUP BY plan_id") as $r) $cnt[(int)$r->plan_id]=(int)$r->n; $b='';
    foreach(lddash_plans(['publish','draft','private']) as $p){
        $pr=lddash_plan_prices($p); $nc=$p['access']==='selected'?sprintf(__('%d selected', 'ld-pro-dashboard'),count($p['courses'])):__('All courses', 'ld-pro-dashboard');
        $b.='<tr><td><strong>'.esc_html($p['title']).'</strong><small>'.esc_html(ucfirst($p['status'])).'</small></td><td><span class="ld-chip" style="margin:0">'.esc_html($p['type_name']).'</span></td><td>'.($pr?esc_html(implode(' · ',$pr)):'—').'</td><td>'.esc_html($nc).'</td><td>'.($p['type']==='company-access'?(int)$p['seats']:'—').'</td><td>'.($cnt[$p['id']]??0).'</td>'
            .'<td class="ld-act"><button type="button" class="ld-btn sm" data-do="modal" data-m="plan" data-id="'.$p['id'].'">'.lddash_icon('edit',15).esc_html__('Edit', 'ld-pro-dashboard') . '</button><button type="button" class="ld-btn sm danger" data-do="plan_delete" data-id="'.$p['id'].'" data-confirm="' . esc_attr__('Move this plan to trash?', 'ld-pro-dashboard') . '">'.lddash_icon('trash',15).'</button></td></tr>';
    }
    return lddash_phead(__('Membership Plans', 'ld-pro-dashboard'),__('Create and edit the plans shown on your pricing page.', 'ld-pro-dashboard'),lddash_btn(__('New plan', 'ld-pro-dashboard'),'data-do="modal" data-m="plan" data-id="0"','','plus').lddash_btn(__('Grant membership', 'ld-pro-dashboard'),'data-do="modal" data-m="grant"','alt','key'))
        .'<div class="ld-card">'.($b?('<div class="ld-tw flat"><table class="ld-t"><thead><tr><th>' . esc_html__('Plan', 'ld-pro-dashboard') . '</th><th>' . esc_html__('Category', 'ld-pro-dashboard') . '</th><th>' . esc_html__('Pricing', 'ld-pro-dashboard') . '</th><th>' . esc_html__('Courses', 'ld-pro-dashboard') . '</th><th>' . esc_html__('Seats', 'ld-pro-dashboard') . '</th><th>' . esc_html__('Active', 'ld-pro-dashboard') . '</th><th></th></tr></thead><tbody>').$b.'</tbody></table></div>':lddash_empty(__('No plans yet — create the first one.', 'ld-pro-dashboard'))).'</div>'
        .'<small class="ld-muted">' . wp_kses_post(sprintf(__('Show plans on any public page with the shortcode %1$s (optional: %2$s).', 'ld-pro-dashboard'),'<code>[ld_membership_plans]</code>','<code>category="company-access" columns="3"</code>')) . '</small>';
}

/** Admin page: Subscriptions (members of plans) + pending seat requests. */
function lddash_sec_members(){
    if(!lddash_is_admin()) return lddash_empty(__('Not available.', 'ld-pro-dashboard'));
    $reqs=''; foreach(lddash_seat_requests() as $q){
        $m=lddash_mem_row($q->mem_id); $p=$m?lddash_plan_data($m->plan_id):null; $g=$m?(int)$m->group_id:0;
        $reqs.='<div class="ld-li"><div class="ld-gi">'.lddash_icon('users',20).'</div><div style="flex:1"><strong>'.esc_html(sprintf(_n('%1$s wants +%2$d seat','%1$s wants +%2$d seats',(int)$q->seats, 'ld-pro-dashboard'),lddash_uname($q->user_id),(int)$q->seats)).'</strong><small>'.esc_html($p?$p['title']:'').($m?' · '.esc_html(sprintf(__('now %1$d / %2$d used', 'ld-pro-dashboard'),lddash_seat_used($g),(int)$m->seats)):'').($q->message?' · '.esc_html($q->message):'').'</small></div>'
            .lddash_btn(__('Approve', 'ld-pro-dashboard'),'data-do="seat_approve" data-id="'.(int)$q->id.'"','sm','check').lddash_btn(__('Reject', 'ld-pro-dashboard'),'data-do="seat_reject" data-id="'.(int)$q->id.'" data-confirm="'.esc_attr__('Reject this request?', 'ld-pro-dashboard').'"','sm danger').'</div>';
    }
    $b='';
    foreach(lddash_mem_query('SELECT * FROM '.lddash_mt().' ORDER BY id DESC LIMIT 300') as $m){
        $p=lddash_plan_data($m->plan_id); $u=get_userdata($m->user_id); $g=(int)$m->group_id;
        $seat=($g&&$m->status==='active')?lddash_seat_used($g).' / '.((int)$m->seats?:'∞'):'—';
        $act='';
        if($m->status!=='active') $act.=lddash_btn($m->status==='pending'?__('Activate', 'ld-pro-dashboard'):__('Reactivate', 'ld-pro-dashboard'),'data-do="mem_activate" data-id="'.(int)$m->id.'"','sm','check');
        else $act.='<span class="ld-inline" style="display:inline-flex;gap:6px;align-items:center"><input type="number" name="days" min="1" value="30" style="width:70px;padding:6px;border:1px solid var(--ld-border);border-radius:8px">'.lddash_btn(__('Extend (days)', 'ld-pro-dashboard'),'data-do="mem_extend" data-id="'.(int)$m->id.'"','sm ghost').'</span>'.lddash_btn(__('Cancel', 'ld-pro-dashboard'),'data-do="mem_cancel" data-id="'.(int)$m->id.'" data-confirm="'.esc_attr__('Cancel this membership and remove the access it gave?', 'ld-pro-dashboard').'"','sm danger');
        $act.='<button type="button" class="ld-ib" title="'.esc_attr__('Delete record', 'ld-pro-dashboard').'" data-do="mem_delete" data-id="'.(int)$m->id.'" data-confirm="' . esc_attr__('Delete this record? Access it gave will be removed.', 'ld-pro-dashboard') . '">'.lddash_icon('trash',15).'</button>';
        $b.='<tr data-status="'.esc_attr($m->status).'" data-s="'.esc_attr(strtolower(($u?$u->display_name.' '.$u->user_email:'').' '.($p?$p['title']:''))).'"><td><strong>'.esc_html($u?$u->display_name:'—').'</strong><small>'.esc_html($u?$u->user_email:'').'</small></td><td>'.esc_html($p?$p['title']:__('(deleted plan)', 'ld-pro-dashboard')).'<small>'.esc_html($p?$p['type_name']:'').' · '.esc_html(str_replace('_',' ',$m->billing)).'</small></td><td>'.lddash_mem_pill($m->status).'</td><td>'.$seat.'</td><td>'.esc_html($m->started?lddash_date($m->started):'—').'</td><td>'.esc_html($m->expires?lddash_date($m->expires):($m->status==='active'?__('Lifetime', 'ld-pro-dashboard'):'—')).'</td><td class="ld-act">'.$act.'</td></tr>';
    }
    return lddash_phead(__('Subscriptions', 'ld-pro-dashboard'),__('Who has which plan, seat usage and requests.', 'ld-pro-dashboard'),lddash_btn(__('Grant membership', 'ld-pro-dashboard'),'data-do="modal" data-m="grant"','','plus'))
        .($reqs?('<div class="ld-card"><h3>' . esc_html__('Seat requests', 'ld-pro-dashboard') . ' <small>' . esc_html__('waiting for you', 'ld-pro-dashboard') . '</small></h3>').$reqs.'</div>':'')
        .'<div class="ld-chips"><button type="button" class="on" data-filter="">' . esc_html__('All', 'ld-pro-dashboard') . '</button><button type="button" data-filter="pending">' . esc_html__('Pending', 'ld-pro-dashboard') . '</button><button type="button" data-filter="active">' . esc_html__('Active', 'ld-pro-dashboard') . '</button><button type="button" data-filter="expired">' . esc_html__('Expired', 'ld-pro-dashboard') . '</button><button type="button" data-filter="cancelled">' . esc_html__('Cancelled', 'ld-pro-dashboard') . '</button></div>'
        .'<div class="ld-card"><div class="ld-toolbar"><input type="text" class="ld-filter" data-t="#ld-mt" placeholder="'.esc_attr__('Search member or plan...', 'ld-pro-dashboard').'"></div>'.($b?('<div class="ld-tw flat"><table class="ld-t" id="ld-mt"><thead><tr><th>' . esc_html__('Member', 'ld-pro-dashboard') . '</th><th>' . esc_html__('Plan', 'ld-pro-dashboard') . '</th><th>' . esc_html__('Status', 'ld-pro-dashboard') . '</th><th>' . esc_html__('Seats', 'ld-pro-dashboard') . '</th><th>' . esc_html__('Started', 'ld-pro-dashboard') . '</th><th>' . esc_html__('Ends', 'ld-pro-dashboard') . '</th><th></th></tr></thead><tbody>').$b.'</tbody></table></div>':lddash_empty(__('No subscriptions yet. Use "Grant membership" or wait for member requests.', 'ld-pro-dashboard'))).'</div>';
}

/* =====================================================================
 * Popups
 * ===================================================================== */

/** Plan create / edit popup. */
add_filter('lddash_modal_plan',function($r,$id,$gid,$uid){
    if(!lddash_is_admin()) return lddash_modal_err(); $p=$id?get_post($id):null; if($id&&(!$p||$p->post_type!=='ld_membership_plan')) return lddash_modal_err(__('Plan not found.', 'ld-pro-dashboard'));
    $d=$id?lddash_plan_data($id):['title'=>'','desc'=>'','status'=>'publish','type_id'=>0,'billing'=>'recurring','currency'=>get_option('woocommerce_currency','USD'),'monthly'=>'','yearly'=>'','once'=>'','access'=>'all','courses'=>[],'seats'=>10,'extra'=>'','days'=>0,'button'=>__('Choose Plan', 'ld-pro-dashboard'),'cta'=>''];
    $cat=[]; $terms=get_terms(['taxonomy'=>'ld_plan_type','hide_empty'=>false]); if(!is_wp_error($terms)){ foreach($terms as $t) $cat[$t->term_id]=$t->name; }
    $cg=''; foreach(lddash_courses() as $c) $cg.='<label class="ld-chk"><input type="checkbox" name="course_ids[]" value="'.(int)$c->ID.'"'.(in_array((int)$c->ID,$d['courses'],true)?' checked':'').'> '.esc_html($c->post_title).'</label>';
    $f='<form class="ld-form" data-do="plan_save"><input type="hidden" name="id" value="'.(int)$id.'">'.lddash_f(__('Plan name', 'ld-pro-dashboard'),'title',$d['title'],'text','required').lddash_ft(__('Short description (shown on the plan card)', 'ld-pro-dashboard'),'excerpt',$p?$p->post_excerpt:'',2)
        .'<div class="ld-fg">'.lddash_fs(__('Category', 'ld-pro-dashboard'),'category',$cat,(string)$d['type_id']).lddash_fs(__('Status', 'ld-pro-dashboard'),'status',['publish'=>__('Published', 'ld-pro-dashboard'),'draft'=>__('Draft', 'ld-pro-dashboard'),'private'=>__('Private', 'ld-pro-dashboard')],$d['status']).lddash_f(__('Currency code', 'ld-pro-dashboard'),'currency',$d['currency'],'text','maxlength="3"').'</div>'
        .'<p class="ld-muted" style="margin:0">'.esc_html__('Single Course plans are one-time payments; Individual and Company plans are Monthly / Yearly.', 'ld-pro-dashboard').'</p>'
        .'<div class="ld-fg">'.lddash_f(__('Monthly price', 'ld-pro-dashboard'),'monthly_price',$d['monthly'],'number','min="0" step="0.01"').lddash_f(__('Yearly price', 'ld-pro-dashboard'),'yearly_price',$d['yearly'],'number','min="0" step="0.01"').lddash_f(__('One-time price (Single Course)', 'ld-pro-dashboard'),'one_time_price',$d['once'],'number','min="0" step="0.01"').'</div>'
        .'<div class="ld-fg">'.lddash_fs(__('Course access', 'ld-pro-dashboard'),'course_access',['all'=>__('All published courses (future ones included)', 'ld-pro-dashboard'),'selected'=>__('Selected courses only', 'ld-pro-dashboard')],$d['access']).lddash_f(__('Access duration in days (0 = by billing: 30 / 365 / lifetime)', 'ld-pro-dashboard'),'access_days',$d['days'],'number','min="0" step="1"').'</div>'
        .'<div class="ld-f"><span>'.esc_html__('Selected courses (used when access = Selected)', 'ld-pro-dashboard').'</span><div class="ld-tgrid">'.($cg?:('<small>' . esc_html__('No courses yet.', 'ld-pro-dashboard') . '</small>')).'</div></div>'
        .'<div class="ld-fg">'.lddash_f(__('Company plans: included employee seats', 'ld-pro-dashboard'),'included_seats',$d['seats'],'number','min="0" step="1"').lddash_f(__('Company plans: price per extra seat', 'ld-pro-dashboard'),'additional_seat_price',$d['extra'],'number','min="0" step="0.01"').'</div>'
        .'<div class="ld-fg">'.lddash_f(__('Button label', 'ld-pro-dashboard'),'button_label',$d['button']).lddash_f(__('Button link (optional)', 'ld-pro-dashboard'),'cta_url',$d['cta'],'url','placeholder="https://"').'</div>'
        .lddash_ft(__('Full description (optional)', 'ld-pro-dashboard'),'content',$p?$p->post_content:'',4).'<div class="ld-row"><button class="ld-btn" type="submit">'.($id?__('Save plan', 'ld-pro-dashboard'):__('Create plan', 'ld-pro-dashboard')).'</button></div></form>';
    return ['title'=>$id?$d['title']:__('New plan', 'ld-pro-dashboard'),'html'=>$f];
},10,4);

/** Grant membership popup (admin). */
add_filter('lddash_modal_grant',function($r,$id,$gid,$uid){
    if(!lddash_is_admin()) return lddash_modal_err(); $po=[]; foreach(lddash_plans() as $p) $po[$p['id']]=$p['title'].' ('.$p['type_name'].')'; if(!$po) return ['title'=>__('Grant membership', 'ld-pro-dashboard'),'html'=>lddash_empty(__('Create and publish a plan first.', 'ld-pro-dashboard'))];
    $f='<form class="ld-form" data-do="mem_grant"><p class="ld-muted" style="margin:0">' . esc_html__('The person must already have an account (Learners → New learner).', 'ld-pro-dashboard') . '</p><div class="ld-fg">'.lddash_f(__('Member email', 'ld-pro-dashboard'),'email','','email','required').lddash_fs(__('Plan', 'ld-pro-dashboard'),'plan',$po).lddash_fs(__('Billing', 'ld-pro-dashboard'),'billing',['monthly'=>__('Monthly', 'ld-pro-dashboard'),'yearly'=>__('Yearly', 'ld-pro-dashboard'),'one_time'=>__('One-time (lifetime)', 'ld-pro-dashboard')]).lddash_f(__('Seats (company plans, blank = plan default)', 'ld-pro-dashboard'),'seats','','number','min="0"').lddash_f(__('Access days (blank = automatic)', 'ld-pro-dashboard'),'days','','number','min="0"').lddash_f(__('Note (optional)', 'ld-pro-dashboard'),'note','').'</div>'
        .'<label class="ld-chk"><input type="checkbox" name="activate" value="1" checked> ' . esc_html__('Activate now (give access immediately)', 'ld-pro-dashboard') . '</label><div class="ld-row"><button class="ld-btn" type="submit">' . esc_html__('Grant membership', 'ld-pro-dashboard') . '</button></div></form>';
    return ['title'=>__('Grant membership', 'ld-pro-dashboard'),'html'=>$f];
},10,4);

/* =====================================================================
 * AJAX actions
 * ===================================================================== */
add_filter('lddash_student_actions',function($a){ return array_merge($a,['plan_request']); });
add_filter('lddash_ajax_actions',function($a){
    $deny=function(){ wp_send_json_error(__('Permission denied.', 'ld-pro-dashboard')); };
    $admins=function($title,$msg) { if(function_exists('lddash_notify_many')&&function_exists('lddash_admin_ids')) lddash_notify_many(lddash_admin_ids(),$title,$msg,'member'); };

    // Create / update a plan (post type + category + the same meta keys the wp-admin box uses).
    $a['plan_save']=function($x) use($deny){
        if(!$x['admin']) $deny(); $id=absint($_POST['id']??0); $title=trim(sanitize_text_field(lddash_in('title'))); if($title==='') wp_send_json_error(__('Plan name is required.', 'ld-pro-dashboard'));
        if($id){ $p=get_post($id); if(!$p||$p->post_type!=='ld_membership_plan') $deny(); }
        $st=in_array($_POST['status']??'',['publish','draft','private'],true)?$_POST['status']:'publish';
        $arr=['post_type'=>'ld_membership_plan','post_title'=>wp_slash($title),'post_excerpt'=>wp_slash(sanitize_textarea_field(lddash_in('excerpt'))),'post_content'=>wp_slash(wp_kses_post(lddash_in('content'))),'post_status'=>$st];
        if($id){ $arr['ID']=$id; $r=wp_update_post($arr,true); } else { $arr['post_author']=get_current_user_id(); $r=wp_insert_post($arr,true); }
        if(is_wp_error($r)) wp_send_json_error($r->get_error_message()); $r=(int)$r;
        $tid=absint($_POST['category']??0); $slug=''; if($tid&&($t=get_term($tid,'ld_plan_type'))&&!is_wp_error($t)){ wp_set_object_terms($r,[$tid],'ld_plan_type'); $slug=$t->slug; }
        update_post_meta($r,'_lddash_billing_type',$slug==='single-course'?'one_time':'recurring');
        update_post_meta($r,'_lddash_course_access',($_POST['course_access']??'')==='selected'?'selected':'all');
        update_post_meta($r,'_lddash_currency',strtoupper(substr(preg_replace('/[^A-Za-z]/','',sanitize_text_field(lddash_in('currency'))),0,3))?:'USD');
        update_post_meta($r,'_lddash_button_label',sanitize_text_field(lddash_in('button_label'))?:'Choose Plan'); update_post_meta($r,'_lddash_cta_url',esc_url_raw(lddash_in('cta_url')));
        foreach(['monthly_price','yearly_price','one_time_price','additional_seat_price'] as $k){ $v=trim((string)lddash_in($k)); if($v!==''&&is_numeric($v)) update_post_meta($r,'_lddash_'.$k,(string)max(0,(float)$v)); else delete_post_meta($r,'_lddash_'.$k); }
        update_post_meta($r,'_lddash_included_seats',absint($_POST['included_seats']??0)); update_post_meta($r,'_lddash_access_days',absint($_POST['access_days']??0));
        update_post_meta($r,'_lddash_course_ids',array_values(array_filter(array_map('absint',(array)($_POST['course_ids']??[])))));
        wp_send_json_success(['msg'=>$id?__('Plan saved', 'ld-pro-dashboard'):__('Plan created', 'ld-pro-dashboard'),'close'=>true]);
    };
    $a['plan_delete']=function($x) use($deny){ $id=$x['id']; if(!$x['admin']||!$id||get_post_type($id)!=='ld_membership_plan') $deny(); wp_trash_post($id); wp_send_json_success(['msg'=>__('Plan moved to trash', 'ld-pro-dashboard')]); };

    // Admin gives a plan to a user.
    $a['mem_grant']=function($x) use($deny){
        if(!$x['admin']) $deny(); $em=sanitize_email($_POST['email']??''); $u=is_email($em)?get_user_by('email',$em):false; if(!$u) wp_send_json_error(__('No account with this email. Create it first (Learners → New learner).', 'ld-pro-dashboard'));
        $pid=absint($_POST['plan']??0); $plan=lddash_plan_data($pid); if(!$plan||$plan['status']!=='publish') wp_send_json_error(__('Please choose a published plan.', 'ld-pro-dashboard'));
        $r=lddash_mem_create($u->ID,$pid,['billing'=>sanitize_key($_POST['billing']??''),'seats'=>sanitize_text_field($_POST['seats']??''),'days'=>sanitize_text_field($_POST['days']??''),'note'=>sanitize_text_field(lddash_in('note')),'status'=>!empty($_POST['activate'])?'active':'pending']);
        if(is_wp_error($r)) wp_send_json_error($r->get_error_message()); wp_send_json_success(['msg'=>!empty($_POST['activate'])?__('Membership activated', 'ld-pro-dashboard'):__('Membership saved as pending', 'ld-pro-dashboard'),'close'=>true]);
    };
    $a['mem_activate']=function($x) use($deny){ if(!$x['admin']||!$x['id']) $deny(); $r=lddash_mem_activate($x['id']); if(is_wp_error($r)) wp_send_json_error($r->get_error_message()); wp_send_json_success(['msg'=>__('Membership activated', 'ld-pro-dashboard')]); };
    $a['mem_cancel']=function($x) use($deny){ if(!$x['admin']||!$x['id']) $deny(); lddash_mem_end($x['id'],'cancelled'); wp_send_json_success(['msg'=>__('Membership cancelled', 'ld-pro-dashboard')]); };
    $a['mem_delete']=function($x) use($deny){
        if(!$x['admin']||!$x['id']) $deny(); global $wpdb; lddash_mem_end($x['id'],'cancelled'); $wpdb->delete(lddash_mt(),['id'=>$x['id']]); $wpdb->delete(lddash_srt(),['mem_id'=>$x['id']]); wp_send_json_success(['msg'=>__('Record deleted', 'ld-pro-dashboard')]);
    };
    $a['mem_extend']=function($x) use($deny){
        if(!$x['admin']||!$x['id']) $deny(); global $wpdb; $r=lddash_mem_row($x['id']); if(!$r) $deny(); $d=max(1,min(3650,absint($_POST['days']??30)));
        $base=max(time(),(int)$r->expires?:time()); $wpdb->update(lddash_mt(),['expires'=>$base+$d*DAY_IN_SECONDS,'reminded'=>0],['id'=>(int)$r->id]);
        lddash_mem_note($r->user_id,__('Your membership was extended', 'ld-pro-dashboard'),sprintf(_n('+%d day','+%d days',$d, 'ld-pro-dashboard'),$d)); wp_send_json_success(['msg'=>sprintf(_n('Extended by %d day','Extended by %d days',$d, 'ld-pro-dashboard'),$d)]);
    };

    // A learner / leader asks for a plan (admin activates it later).
    $a['plan_request']=function($x) use($admins){
        $uid=get_current_user_id(); $pid=absint($_POST['plan']??0); $plan=lddash_plan_data($pid); if(!$plan||$plan['status']!=='publish') wp_send_json_error(__('Plan not found.', 'ld-pro-dashboard'));
        foreach(lddash_user_mems($uid) as $m){ if((int)$m->plan_id===$pid&&in_array($m->status,['active','pending'],true)) wp_send_json_error(__('You already have this plan or a pending request for it.', 'ld-pro-dashboard')); }
        $bo=lddash_plan_billing_opts($plan); $bil=sanitize_key($_POST['billing']??''); if(!isset($bo[$bil])) $bil=key($bo);
        $r=lddash_mem_create($uid,$pid,['billing'=>$bil,'status'=>'pending','note'=>__('Requested from the dashboard', 'ld-pro-dashboard')]); if(is_wp_error($r)) wp_send_json_error($r->get_error_message());
        $admins(sprintf(__('%s requested a plan', 'ld-pro-dashboard'),lddash_uname($uid)),$plan['title']); wp_send_json_success(['msg'=>__('Request sent — you will be notified when it is active', 'ld-pro-dashboard')]);
    };

    // A company owner asks for more employee seats.
    $a['seat_request']=function($x) use($deny,$admins){
        $mid=absint($_POST['mem']??0); $m=lddash_mem_row($mid); $uid=get_current_user_id(); if(!$m||(int)$m->user_id!==$uid||$m->status!=='active'||!(int)$m->group_id) $deny();
        $n=max(1,min(1000,absint($_POST['seats']??1))); if(lddash_seat_requests($mid)) wp_send_json_error(__('You already have a pending seat request.', 'ld-pro-dashboard'));
        global $wpdb; $wpdb->insert(lddash_srt(),['mem_id'=>$mid,'user_id'=>$uid,'seats'=>$n,'message'=>mb_substr(sanitize_text_field(lddash_in('message')),0,200),'status'=>'pending','created'=>time()]);
        $admins(sprintf(_n('%1$s requests +%2$d seat','%1$s requests +%2$d seats',$n, 'ld-pro-dashboard'),lddash_uname($uid),$n),__('Company plan seat request', 'ld-pro-dashboard')); wp_send_json_success(['msg'=>__('Seat request sent', 'ld-pro-dashboard')]);
    };
    $a['seat_approve']=function($x) use($deny){
        if(!$x['admin']||!$x['id']) $deny(); global $wpdb; $q=lddash_mem_query('SELECT * FROM '.lddash_srt().' WHERE id=%d AND status=%s',[$x['id'],'pending']); if(!$q) wp_send_json_error(__('Request not found.', 'ld-pro-dashboard')); $q=$q[0]; $m=lddash_mem_row($q->mem_id); if(!$m) wp_send_json_error(__('Subscription not found.', 'ld-pro-dashboard'));
        $wpdb->update(lddash_mt(),['seats'=>(int)$m->seats+(int)$q->seats],['id'=>(int)$m->id]); $wpdb->update(lddash_srt(),['status'=>'approved','resolved'=>time()],['id'=>(int)$q->id]);
        lddash_mem_note($q->user_id,__('Seat request approved', 'ld-pro-dashboard'),sprintf(_n('+%d seat added to your company plan','+%d seats added to your company plan',(int)$q->seats, 'ld-pro-dashboard'),(int)$q->seats)); wp_send_json_success(['msg'=>sprintf(_n('Approved: +%d seat','Approved: +%d seats',(int)$q->seats, 'ld-pro-dashboard'),(int)$q->seats)]);
    };
    $a['seat_reject']=function($x) use($deny){
        if(!$x['admin']||!$x['id']) $deny(); global $wpdb; $q=lddash_mem_query('SELECT * FROM '.lddash_srt().' WHERE id=%d AND status=%s',[$x['id'],'pending']); if(!$q) wp_send_json_error(__('Request not found.', 'ld-pro-dashboard'));
        $wpdb->update(lddash_srt(),['status'=>'rejected','resolved'=>time()],['id'=>(int)$q[0]->id]); lddash_mem_note($q[0]->user_id,__('Seat request was not approved', 'ld-pro-dashboard'),__('Please contact the administrator.', 'ld-pro-dashboard')); wp_send_json_success(['msg'=>__('Request rejected', 'ld-pro-dashboard')]);
    };
    return $a;
});
