<?php
/**
 * Frontend - learner progress screens: status donut, 30-day activity chart, "My Progress" page with time spent, quiz average and activity log.
 * Used on the student dashboard, in "My Learning" and in the learner popup (what leaders / admins see for one learner).
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit; // Exit if accessed directly.
}

/** Legend under the activity chart (colors match lddash_svg_lines series). */
function lddash_activity_legend(){
    return '<div class="ld-lg"><span><i style="background:var(--ld-primary)"></i>' . esc_html__('Course access', 'ld-pro-dashboard') . '</span><span><i style="background:var(--ld-success)"></i>' . esc_html__('Completions', 'ld-pro-dashboard') . '</span><span><i style="background:var(--ld-accent)"></i>' . esc_html__('Lessons done', 'ld-pro-dashboard') . '</span><span><i style="background:var(--ld-warning)"></i>' . esc_html__('Quizzes', 'ld-pro-dashboard') . '</span></div>';
}

/** Two cards: Not started / In progress / Completed donut + the learner's own 30-day activity chart. */
function lddash_learner_overview($uid){
    $uid=(int)$uid; $no=$pr=$dn=0;
    foreach(lddash_user_courses($uid) as $c){ if($c['fin']) $dn++; elseif($c['pct']>0) $pr++; else $no++; }
    list($lab,$sr)=lddash_activity_series(30,[$uid]);
    $chart=lddash_svg_lines($lab,['Course access'=>['color'=>'var(--ld-primary)','data'=>$sr['acc']],'Completions'=>['color'=>'var(--ld-success)','data'=>$sr['cmp']],'Lessons done'=>['color'=>'var(--ld-accent)','data'=>$sr['les']],'Quizzes'=>['color'=>'var(--ld-warning)','data'=>$sr['qz']]]);
    return '<div class="ld-grid2"><div class="ld-card"><h3>' . esc_html__('Course status', 'ld-pro-dashboard') . '</h3>'.lddash_status_donut($no,$pr,$dn,__('Your enrolled courses', 'ld-pro-dashboard')).'</div>'
        .'<div class="ld-card"><h3>' . esc_html__('Activity', 'ld-pro-dashboard') . ' <small>' . esc_html__('last 30 days', 'ld-pro-dashboard') . '</small></h3>'.$chart.lddash_activity_legend().'</div></div>';
}

/** Last LearnDash activity time of one learner inside one course. */
function lddash_user_course_last($uid,$cid){
    global $wpdb; $t=lddash_tbl(); if(!$t) return 0;
    $wpdb->suppress_errors(true);
    $v=(int)$wpdb->get_var($wpdb->prepare("SELECT MAX(activity_updated) FROM $t WHERE user_id=%d AND (post_id=%d OR course_id=%d)",$uid,$cid,$cid));
    $wpdb->suppress_errors(false); return $v;
}

/** Average quiz percentage of one learner inside one course (null = no attempts). */
function lddash_user_course_quiz_avg($uid,$cid){
    $s=0; $n=0; foreach(lddash_user_quizzes($uid) as $a){ if((int)($a['course']??0)===(int)$cid){ $s+=(float)($a['percentage']??0); $n++; } }
    return $n?(int)round($s/$n):null;
}

/** Student page "My Progress": totals, status donut, activity chart, one card per course and the activity log. */
function lddash_sec_myprogress(){
    $uid=get_current_user_id(); $cs=lddash_user_courses($uid); $s=lddash_user_summary($uid); $steps=0; $spent=0; $cards='';
    foreach($cs as $c){
        $steps+=(int)$c['done']; $last=lddash_user_course_last($uid,$c['id']);
        $sp=lddash_course_spent($uid,$c['id'],0); $spent+=$sp; $qa=lddash_user_course_quiz_avg($uid,$c['id']);
        $st=$c['fin']?[__('Completed', 'ld-pro-dashboard'),'ok']:($c['pct']>0?[__('In progress', 'ld-pro-dashboard'),'warn']:[__('Not started', 'ld-pro-dashboard'),'mut']);
        $cards.='<div class="ld-card ld-pc"><div class="ld-pcr">'.lddash_ring($c['pct'],84).'</div><div class="ld-pcb"><span class="ld-pill '.$st[1].'">'.$st[0].'</span><h4>'.esc_html($c['title']).'</h4>'
            .'<div class="ld-pcm"><span>'.lddash_icon('check',14).' '.esc_html(sprintf(__('%1$d / %2$d steps', 'ld-pro-dashboard'),(int)$c['done'],(int)$c['total'])).'</span><span>'.lddash_icon('clock',14).' '.esc_html(sprintf(__('%s spent', 'ld-pro-dashboard'),$sp?lddash_dur($sp):'—')).'</span><span>'.lddash_icon('file',14).' '.esc_html(sprintf(__('Quiz avg %s', 'ld-pro-dashboard'),$qa===null?'—':$qa.'%')).'</span><span>'.lddash_icon('activity',14).' '.esc_html($last?lddash_date($last):__('No activity', 'ld-pro-dashboard')).'</span></div>'
            .'<div class="ld-row"><a class="ld-btn sm" href="'.esc_url($c['url']).'">'.($c['fin']?__('Review', 'ld-pro-dashboard'):($c['pct']>0?__('Continue', 'ld-pro-dashboard'):__('Start', 'ld-pro-dashboard'))).'</a>'.($c['cert']?'<a class="ld-btn sm alt" target="_blank" href="'.esc_url($c['cert']).('">' . esc_html__('Certificate', 'ld-pro-dashboard') . '</a>'):'').'</div></div></div>';
    }
    $o=lddash_phead(__('My Progress', 'ld-pro-dashboard'),__('Your learning progress, activity and time spent.', 'ld-pro-dashboard'));
    $o.='<div class="ld-stats sm4">'.lddash_stat(__('Average progress', 'ld-pro-dashboard'),$s['avg'].'%','trend',1).lddash_stat(__('Steps completed', 'ld-pro-dashboard'),$steps,'check',2).lddash_stat(__('Time spent', 'ld-pro-dashboard'),$spent?lddash_dur($spent):'—','clock',3).lddash_stat(__('Quizzes passed', 'ld-pro-dashboard'),$s['passed'].' / '.$s['quizzes'],'file',5).'</div>';
    $o.=lddash_learner_overview($uid);
    $o.='<h3 class="ld-h">' . esc_html__('Course progress', 'ld-pro-dashboard') . '</h3>'.($cards?'<div class="ld-pgrid">'.$cards.'</div>':lddash_empty(lddash_cfg()['texts']['empty_courses']));
    list($tot,$rows)=lddash_rep_activity(lddash_rf_empty(),15,0,$uid); $b='';
    foreach($rows as $r){ list($lbl,$cls)=lddash_act_label($r); $b.='<tr><td><span class="ld-pill '.$cls.'">'.esc_html($lbl).'</span></td><td>'.esc_html(get_the_title($r->post_id)?:'—').'</td><td>'.esc_html($r->activity_updated?wp_date(get_option('date_format').' H:i',(int)$r->activity_updated):'—').'</td></tr>'; }
    return $o.'<h3 class="ld-h">' . esc_html__('Recent activity', 'ld-pro-dashboard') . '</h3><div class="ld-card">'.($b?('<div class="ld-tw flat"><table class="ld-t"><thead><tr><th>' . esc_html__('Activity', 'ld-pro-dashboard') . '</th><th>' . esc_html__('Item', 'ld-pro-dashboard') . '</th><th>' . esc_html__('When', 'ld-pro-dashboard') . '</th></tr></thead><tbody>').$b.'</tbody></table></div>':lddash_empty(__('No activity yet.', 'ld-pro-dashboard'))).'</div>';
}
