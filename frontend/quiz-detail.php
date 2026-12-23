<?php
/**
 * Frontend - quiz attempt detail popup (the "View" button on every quiz result row).
 *
 * Shows, like ProPanel: the attempt summary (score, %, result, points, time spent, date) and, when LearnDash statistics
 * were recorded for the attempt, every question with the learner's answer, correct / incorrect status, points, hints and time.
 *
 * It plugs into the existing AJAX layer with the 'lddash_ajax_actions' / 'lddash_student_actions' filters, so nothing in the
 * core AJAX switch had to change. Learners can only open their own attempts; leaders only attempts of their own learners.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit; // Exit if accessed directly.
}

/**
 * "View" button for one quiz attempt row. $at = completion time of the attempt, $ref = LearnDash statistic reference (0 if none).
 */
function lddash_quiz_view_btn($uid,$qid,$ref,$at,$back=''){
    return '<button type="button" class="ld-btn sm" data-do="quiz_view" data-user="'.(int)$uid.'" data-quiz="'.(int)$qid.'" data-ref="'.(int)$ref.'" data-at="'.(int)$at.'"'.($back?' data-back="'.esc_attr($back).'"':'').'>'.lddash_icon('eye',15).esc_html__('View', 'ld-pro-dashboard') . '</button>';
}

/**
 * Permission: a learner may open their own attempt, admins any attempt, leaders attempts of learners in their groups.
 */
function lddash_quiz_view_allowed($uid){
    $uid=(int)$uid; if(!$uid||!is_user_logged_in()) return false;
    return $uid===get_current_user_id()||lddash_can_manage_user($uid);
}

/** True when an essay question of the attempt is still waiting to be graded. */
function lddash_quiz_pending($graded){
    if(!is_array($graded)) return false;
    foreach($graded as $g){ if(is_array($g)&&($g['status']??'')==='not_graded') return true; }
    return false;
}

/**
 * Finds one attempt of a learner and returns it in a common shape (or null).
 * First looks in the learner's quiz history (user meta, same source as the learner tables), then in the LearnDash activity table.
 */
function lddash_quiz_attempt($uid,$qid,$ref,$at){
    foreach(lddash_user_quizzes($uid) as $a){
        $same=($ref>0&&(int)($a['statistic_ref_id']??0)===$ref)
            ||($qid&&$at&&(int)($a['quiz']??0)===$qid&&((int)($a['completed']??0)===$at||(int)($a['time']??0)===$at));
        if(!$same) continue;
        return ['quiz'=>(int)($a['quiz']??$qid),'course'=>(int)($a['course']??0),'score'=>(int)($a['score']??0),'count'=>(int)($a['count']??0),'pct'=>(float)($a['percentage']??0),
            'pass'=>!empty($a['pass']),'points'=>$a['points']??null,'total'=>$a['total_points']??null,'started'=>(int)($a['started']??0),
            'done'=>(int)(($a['completed']??0)?:($a['time']??0)),'spent'=>(int)($a['timespent']??0),'ref'=>(int)($a['statistic_ref_id']??0),'pending'=>lddash_quiz_pending($a['graded']??null)];
    }
    global $wpdb; $t=lddash_tbl(); if(!$t||!$qid||!$at) return null; $m=$wpdb->prefix.'learndash_user_activity_meta';
    $wpdb->suppress_errors(true);
    $r=$wpdb->get_row($wpdb->prepare("SELECT activity_id,course_id,activity_status,activity_started,activity_completed,activity_updated FROM $t WHERE user_id=%d AND post_id=%d AND activity_type='quiz' AND (activity_completed=%d OR activity_updated=%d) ORDER BY activity_id DESC LIMIT 1",$uid,$qid,$at,$at));
    $meta=[]; if($r){ foreach((array)$wpdb->get_results($wpdb->prepare("SELECT activity_meta_key k, activity_meta_value v FROM $m WHERE activity_id=%d",$r->activity_id)) as $x) $meta[$x->k]=$x->v; }
    $wpdb->suppress_errors(false);
    if(!$r) return null;
    return ['quiz'=>$qid,'course'=>(int)$r->course_id,'score'=>(int)($meta['score']??0),'count'=>(int)($meta['count']??0),'pct'=>(float)($meta['percentage']??0),'pass'=>!empty($r->activity_status),
        'points'=>$meta['points']??null,'total'=>$meta['total_points']??null,'started'=>(int)$r->activity_started,'done'=>(int)($r->activity_completed?:$r->activity_updated),
        'spent'=>(int)($meta['timespent']??0),'ref'=>(int)($meta['statistic_ref_id']??0),'pending'=>false];
}

/** Name of a LearnDash quiz statistics table (via LearnDash's own table registry, then the default name). Empty string if missing. */
function lddash_quiz_tbl($slug,$default){
    global $wpdb; $c=[];
    if(class_exists('LDLMS_DB')&&method_exists('LDLMS_DB','get_table_name')){ try{ $n=LDLMS_DB::get_table_name($slug); if(is_string($n)&&$n!=='') $c[]=$n; }catch(\Throwable $e){} }
    $c[]=$wpdb->prefix.$default;
    foreach(array_unique($c) as $t){ if($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$t))===$t) return $t; }
    return '';
}

/**
 * The recorded per-question statistics of one attempt (array of rows) or null when there are none.
 * The statistic reference must belong to the learner, so one learner can never read another learner's answers.
 */
function lddash_quiz_stat_rows($uid,$ref){
    global $wpdb; if($ref<1) return null;
    $rt=lddash_quiz_tbl('quiz_statistic_ref','learndash_pro_quiz_statistic_ref'); $st=lddash_quiz_tbl('quiz_statistic','learndash_pro_quiz_statistic'); if(!$rt||!$st) return null;
    $wpdb->suppress_errors(true);
    $own=(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $rt WHERE statistic_ref_id=%d AND user_id=%d",$ref,$uid));
    $rows=$own?(array)$wpdb->get_results($wpdb->prepare("SELECT * FROM $st WHERE statistic_ref_id=%d",$ref)):[];
    $wpdb->suppress_errors(false);
    return $rows?:null;
}

/** LearnDash question model (text, type, answers) for a pro-quiz question id, or null. */
function lddash_quiz_pro_question($pro_id){
    static $m=null; if(!class_exists('WpProQuiz_Model_QuestionMapper')) return null;
    try{ if($m===null) $m=new WpProQuiz_Model_QuestionMapper(); $q=$m->fetchById((int)$pro_id); return (is_object($q)&&method_exists($q,'getAnswerType')&&(int)$q->getId()>0)?$q:null; }
    catch(\Throwable $e){ return null; }
}

/** Decodes the stored answer of a question into an array. */
function lddash_quiz_decode($raw){
    if(is_array($raw)) return $raw; $raw=(string)$raw; $d=json_decode($raw,true);
    if(json_last_error()!==JSON_ERROR_NONE) return $raw===''?[]:[$raw];
    return is_array($d)?$d:(($d===null||$d==='')?[]:[$d]);
}

/** HTML of one question card. $reveal = show the correct answers the learner missed (admins / leaders only). */
function lddash_quiz_q_html($n,$row,$q,$post_id,$uid,$reveal){
    $types=['single'=>__('Single choice', 'ld-pro-dashboard'),'multiple'=>__('Multiple choice', 'ld-pro-dashboard'),'free_answer'=>__('Free choice', 'ld-pro-dashboard'),'sort_answer'=>__('Sorting', 'ld-pro-dashboard'),'matrix_sort_answer'=>__('Matrix sorting', 'ld-pro-dashboard'),'cloze_answer'=>__('Fill in the blank', 'ld-pro-dashboard'),'assessment_answer'=>__('Assessment', 'ld-pro-dashboard'),'essay'=>__('Essay / open answer', 'ld-pro-dashboard')];
    $ok=(int)($row->correct_count??0)>0; $bad=!$ok&&(int)($row->incorrect_count??0)>0;
    $type=$q?(string)$q->getAnswerType():''; $text=$q?trim((string)$q->getQuestion()):''; $title=$q?trim((string)$q->getTitle()):'';
    if($text===''&&$post_id) $text=trim((string)get_post_field('post_content',$post_id));
    if($title===''&&$post_id) $title=(string)get_the_title($post_id);
    $sel=lddash_quiz_decode($row->answer_data??''); $resp='';
    if($q&&in_array($type,['single','multiple'],true)){
        foreach((array)$q->getAnswerData() as $i=>$a){
            $chosen=!empty($sel[$i]); $right=method_exists($a,'isCorrect')&&$a->isCorrect();
            $label=$a->isHtml()?wp_kses_post($a->getAnswer()):esc_html($a->getAnswer()); $tag='';
            if($chosen) $tag='<span class="ld-pill '.($right?'ok':'bad').'">' . esc_html__('Your answer', 'ld-pro-dashboard').($right?' ✓':' ✗').'</span>';
            elseif($right&&$reveal) $tag='<span class="ld-pill ok">' . esc_html__('Correct answer', 'ld-pro-dashboard') . '</span>';
            $resp.='<li class="'.($chosen?'sel '.($right?'ok':'bad'):($right&&$reveal?'cor':'')).'"><span>'.$label.'</span>'.$tag.'</li>';
        }
        if($resp) $resp='<ul class="ld-qa">'.$resp.'</ul>';
    } elseif(in_array($type,['free_answer','cloze_answer'],true)){
        $vals=array_filter(array_map(function($v){ return is_scalar($v)?trim((string)$v):''; },$sel),'strlen');
        if($vals) $resp='<div class="ld-qr"><small>' . esc_html__('Learner response', 'ld-pro-dashboard') . '</small>'.esc_html(implode(' · ',$vals)).'</div>';
    } elseif($type==='essay'){
        $gid=(int)($sel['graded_id']??0);
        if($gid&&get_post_type($gid)==='sfwd-essays'&&(int)get_post_field('post_author',$gid)===(int)$uid) $resp='<div class="ld-qr"><small>' . esc_html__('Essay response', 'ld-pro-dashboard') . '</small>'.wp_kses_post(get_post_field('post_content',$gid)).'</div>';
    }
    $maxp=($q&&method_exists($q,'getPoints')&&!(method_exists($q,'isAnswerPointsActivated')&&$q->isAnswerPointsActivated()))?(int)$q->getPoints():null;
    $status=$ok?('<span class="ld-pill ok">' . esc_html__('Correct', 'ld-pro-dashboard') . '</span>'):($bad?('<span class="ld-pill bad">' . esc_html__('Incorrect', 'ld-pro-dashboard') . '</span>'):($type==='essay'?('<span class="ld-pill warn">' . esc_html__('Pending review', 'ld-pro-dashboard') . '</span>'):('<span class="ld-pill mut">' . esc_html__('Not graded', 'ld-pro-dashboard') . '</span>')));
    $meta=[]; if($type&&isset($types[$type])) $meta[]=$types[$type];
    if(isset($row->points)) $meta[]=sprintf(__('Points: %s', 'ld-pro-dashboard'),(int)$row->points.($maxp!==null?' / '.$maxp:''));
    if((int)($row->hint_count??0)>0) $meta[]=__('Hint used', 'ld-pro-dashboard');
    if((int)($row->question_time??0)>0) $meta[]=sprintf(__('Time: %s', 'ld-pro-dashboard'),lddash_dur((int)$row->question_time));
    return '<div class="ld-qi '.($ok?'ok':($bad?'bad':'pend')).'"><div class="ld-qh"><div class="ld-qt">'.($title!==''&&$title!==$text?'<small>'.esc_html(sprintf(__('Q%d', 'ld-pro-dashboard'),(int)$n)).' · '.esc_html($title).'</small>':'<small>'.esc_html(sprintf(__('Q%d', 'ld-pro-dashboard'),(int)$n)).'</small>').($text!==''?wp_kses_post($text):'').'</div>'.$status.'</div>'.$resp.($meta?'<div class="ld-qm">'.esc_html(implode('  ·  ',$meta)).'</div>':'').'</div>';
}

/**
 * Builds the popup: attempt summary + question details. Returns ['title'=>..., 'html'=>...].
 */
function lddash_quiz_view_modal($uid,$qid,$ref,$at,$back=''){
    if(!lddash_quiz_view_allowed($uid)) return lddash_modal_err();
    $att=lddash_quiz_attempt($uid,$qid,$ref,$at); if(!$att) return lddash_modal_err(__('Quiz attempt not found.', 'ld-pro-dashboard'));
    $qid=$att['quiz']?:$qid; $u=get_userdata($uid); $reveal=lddash_is_admin()||lddash_is_leader();
    $dt=function($t){ return $t?wp_date(get_option('date_format').' '.get_option('time_format'),(int)$t):'—'; };
    $o=''; if($back==='user'&&$uid!==get_current_user_id()&&lddash_can_manage_user($uid)) $o.='<div class="ld-row" style="margin:0 0 14px">'.lddash_btn(__('Back to learner', 'ld-pro-dashboard'),'data-do="modal" data-m="user" data-id="'.(int)$uid.'"','sm ghost').'</div>';
    $o.='<div class="ld-qmeta"><span><b>' . esc_html__('Learner:', 'ld-pro-dashboard') . '</b> '.esc_html($u?$u->display_name:'—').'</span><span><b>' . esc_html__('Course:', 'ld-pro-dashboard') . '</b> '.esc_html($att['course']?get_the_title($att['course']):'—').'</span><span><b>' . esc_html__('Started:', 'ld-pro-dashboard') . '</b> '.esc_html($dt($att['started'])).'</span><span><b>' . esc_html__('Completed:', 'ld-pro-dashboard') . '</b> '.esc_html($dt($att['done'])).'</span></div>';
    $pts=($att['points']!==null&&$att['points']!=='')?(int)$att['points'].(($att['total']!==null&&$att['total']!=='')?' / '.(int)$att['total']:''):'—';
    $o.='<div class="ld-stats sm">'.lddash_stat(__('Score', 'ld-pro-dashboard'),$att['count']?$att['score'].' / '.$att['count']:'—','file',1).lddash_stat(__('Percentage', 'ld-pro-dashboard'),round($att['pct']).'%','trend',4)
        .lddash_stat(__('Result', 'ld-pro-dashboard'),$att['pending']?__('Pending review', 'ld-pro-dashboard'):($att['pass']?__('Passed', 'ld-pro-dashboard'):__('Failed', 'ld-pro-dashboard')),$att['pass']?'check':'alert',$att['pass']?2:6).lddash_stat(__('Points', 'ld-pro-dashboard'),$pts,'award',6)
        .lddash_stat(__('Time spent', 'ld-pro-dashboard'),$att['spent']?lddash_dur($att['spent']):'—','clock',3).lddash_stat(__('Attempt date', 'ld-pro-dashboard'),lddash_date($att['done']),'activity',5).'</div>';
    $rows=lddash_quiz_stat_rows($uid,$att['ref']);
    $o.='<h3 class="ld-h" style="margin-top:6px">' . esc_html__('Question details', 'ld-pro-dashboard') . '</h3>';
    if(!$rows){
        return ['title'=>$qid?get_the_title($qid):__('Quiz result', 'ld-pro-dashboard'),'html'=>$o.lddash_empty(__('Question-level details were not recorded for this attempt. Turn on "Statistics" in the quiz settings to record every answer for future attempts.', 'ld-pro-dashboard'))];
    }
    $order=[]; $post_by_pro=[];
    if($qid&&function_exists('learndash_get_quiz_questions')){ $i=0; foreach((array)learndash_get_quiz_questions($qid) as $pid=>$pro){ $order[(int)$pro]=$i++; $post_by_pro[(int)$pro]=(int)$pid; } }
    $idx=0; $rows=array_map(function($r) use(&$idx){ $r->_i=$idx++; return $r; },$rows);
    usort($rows,function($a,$b) use($order){ $x=$order[(int)$a->question_id]??9999; $y=$order[(int)$b->question_id]??9999; return $x===$y?$a->_i<=>$b->_i:$x<=>$y; });
    $c=0; $w=0; $na=0; $cards=''; $n=0;
    foreach($rows as $r){
        $n++; $pro=(int)$r->question_id; $pid=$post_by_pro[$pro]??0;
        if(!$pid&&function_exists('learndash_get_question_post_by_pro_id')){ $pid=(int)learndash_get_question_post_by_pro_id($pro); }
        if((int)($r->correct_count??0)>0) $c++; elseif((int)($r->incorrect_count??0)>0) $w++; else $na++;
        $cards.=lddash_quiz_q_html($n,$r,lddash_quiz_pro_question($pro),$pid,$uid,$reveal);
    }
    $o.='<div class="ld-mini"><div><b>'.$c.'</b><span>' . esc_html__('Correct', 'ld-pro-dashboard') . '</span></div><div><b>'.$w.'</b><span>' . esc_html__('Incorrect', 'ld-pro-dashboard') . '</span></div><div><b>'.$na.'</b><span>' . esc_html__('Not graded', 'ld-pro-dashboard') . '</span></div></div>'.$cards;
    return ['title'=>$qid?get_the_title($qid):__('Quiz result', 'ld-pro-dashboard'),'html'=>$o];
}

/* ---------- AJAX: open the popup (learners may open their own attempts) ---------- */
add_filter('lddash_student_actions',function($a){ return array_merge($a,['quiz_view']); });
add_filter('lddash_ajax_actions',function($a){
    $a['quiz_view']=function($x){
        $uid=absint($_POST['user']??0); if(!lddash_is_admin()&&!lddash_is_leader()) $uid=get_current_user_id();   // learners: always their own
        wp_send_json_success(lddash_quiz_view_modal($uid,absint($_POST['quiz']??0),absint($_POST['ref']??0),absint($_POST['at']??0),sanitize_key($_POST['back']??'')));
    };
    return $a;
});
