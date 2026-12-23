<?php
/**
 * Frontend - ProPanel-style reporting: overview block, course / user / group / activity / progress reports, SVG charts and CSV export.
 * Admins see everything; group leaders only see their own groups, courses and learners.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit; // Exit if accessed directly.
}

/** Seconds -> HH:MM:SS. */
function lddash_dur($s){ $s=max(0,(int)$s); return sprintf('%02d:%02d:%02d',floor($s/3600),floor($s%3600/60),$s%60); }

/** Safe percentage helper. */
function lddash_pct($a,$b){ return $b>0?(int)round($a/$b*100):0; }

/**
 * Reads the report filters sent by the filter bar (course, group, student search, dates, type, page).
 */
function lddash_rf(){
    $d=function($k,$end=false){
        $v=sanitize_text_field($_POST[$k]??''); if(!preg_match('/^\d{4}-\d{2}-\d{2}$/',$v)) return ['',0];
        try{ $dt=new DateTime($v.($end?' 23:59:59':' 00:00:00'),wp_timezone()); return [$v,$dt->getTimestamp()]; }catch(\Exception $e){ return ['',0]; }
    };
    list($from,$ft)=$d('rfrom'); list($to,$tt)=$d('rto',true);
    $f=['course'=>absint($_POST['rcourse']??0),'group'=>absint($_POST['rgroup']??0),'q'=>sanitize_text_field($_POST['rq']??''),'from'=>$from,'to'=>$to,'ft'=>$ft,'tt'=>$tt,'type'=>sanitize_key($_POST['rtype']??''),'page'=>max(1,absint($_POST['rpage']??1))];
    if($f['group']&&!in_array($f['group'],lddash_leader_groups(),true)) $f['group']=-1; // not allowed -> empty result
    return $f;
}

/** Default (empty) filter set. */
function lddash_rf_empty(){ return ['course'=>0,'group'=>0,'q'=>'','from'=>'','to'=>'','ft'=>0,'tt'=>0,'type'=>'','page'=>1]; }

/**
 * Learner IDs allowed by the filters. null = everyone (admin without any narrowing), array = exact list (may be empty).
 */
function lddash_rep_scope($f,$use_course=true){
    $ids=null;
    if(!lddash_is_admin()) $ids=lddash_scope_ids();
    if($f['group']){ $g=$f['group']>0?lddash_group_users($f['group']):[]; $ids=($ids===null)?$g:array_values(array_intersect($ids,$g)); }
    if($use_course&&$f['course']){ $c=lddash_course_user_ids($f['course']); $ids=($ids===null)?$c:array_values(array_intersect($ids,$c)); }
    if($f['q']!==''){ $q=array_map('intval',get_users(['search'=>'*'.$f['q'].'*','search_columns'=>['user_login','user_email','display_name'],'fields'=>'ID','number'=>300])); $ids=($ids===null)?$q:array_values(array_intersect($ids,$q)); }
    return $ids;
}

/**
 * Course IDs the current user may report on (admin: all published, leader: courses of own groups) narrowed by the filters.
 */
function lddash_rep_course_ids($f){
    if(lddash_is_admin()) $ids=array_map('intval',get_posts(['post_type'=>'sfwd-courses','post_status'=>'publish','numberposts'=>-1,'fields'=>'ids','orderby'=>'title','order'=>'ASC']));
    else { $ids=[]; foreach(lddash_leader_groups() as $g) $ids=array_merge($ids,lddash_group_courses($g)); $ids=array_values(array_unique($ids)); }
    if($f['group']>0) $ids=array_values(array_intersect($ids,lddash_group_courses($f['group']))); elseif($f['group']<0) $ids=[];
    if($f['course']) $ids=in_array($f['course'],$ids,true)?[$f['course']]:[];
    return $ids;
}

/** Time a learner spent in a course in seconds (LearnDash function when available, otherwise started -> last activity). */
function lddash_course_spent($uid,$cid,$fallback=0){
    if(function_exists('learndash_get_user_course_attempts_time_spent')){ $v=learndash_get_user_course_attempts_time_spent($uid,$cid); if(is_numeric($v)&&$v>0) return (int)$v; }
    return (int)$fallback;
}

/**
 * Builds the numbers for the Course Report: enrolled, not started, in progress, completed, avg quiz score, avg time to complete, avg time spent.
 */
function lddash_rep_course_rows($f){
    static $cache=[]; $ck=md5(wp_json_encode($f).get_current_user_id()); if(isset($cache[$ck])) return $cache[$ck];
    global $wpdb; $t=lddash_tbl(); $m=$wpdb->prefix.'learndash_user_activity_meta'; $scope=lddash_rep_scope($f); $rows=[];
    foreach(lddash_rep_course_ids($f) as $cid){
        $en=lddash_course_user_ids($cid); if($scope!==null) $en=array_values(array_intersect($en,$scope));
        $n=count($en); $st=$co=0; $ttc=[]; $spent=[]; $avgq=null;
        if($t&&$n){
            $small=$n<=3000; $flip=$small?[]:array_flip($en);
            $in=$small?' AND user_id IN ('.implode(',',array_map('intval',$en)).')':'';
            $dt=($f['ft']?' AND activity_updated>='.(int)$f['ft']:'').($f['tt']?' AND activity_updated<='.(int)$f['tt']:'');
            $r=(array)$wpdb->get_results($wpdb->prepare("SELECT user_id,MAX(activity_status) s,MIN(activity_started) a,MAX(activity_completed) c,MAX(activity_updated) u FROM $t WHERE activity_type='course' AND post_id=%d $in $dt GROUP BY user_id",$cid));
            foreach($r as $x){
                if(!$small&&!isset($flip[(int)$x->user_id])) continue;
                if((int)$x->a>0||(int)$x->u>0){
                    $st++; if(count($spent)<60){ $fb=($x->u>$x->a&&$x->a>0)?(int)$x->u-(int)$x->a:0; $spent[]=lddash_course_spent((int)$x->user_id,$cid,$fb); }
                }
                if((int)$x->s===1){ $co++; if((int)$x->c>(int)$x->a&&(int)$x->a>0) $ttc[]=(int)$x->c-(int)$x->a; }
            }
            $inq=$small?' AND a.user_id IN ('.implode(',',array_map('intval',$en)).')':'';
            $dtq=($f['ft']?' AND a.activity_updated>='.(int)$f['ft']:'').($f['tt']?' AND a.activity_updated<='.(int)$f['tt']:'');
            $wpdb->suppress_errors(true);
            $q=$wpdb->get_var($wpdb->prepare("SELECT AVG(CAST(mm.activity_meta_value AS DECIMAL(8,2))) FROM $t a INNER JOIN $m mm ON mm.activity_id=a.activity_id AND mm.activity_meta_key='percentage' WHERE a.activity_type='quiz' AND a.course_id=%d $inq $dtq",$cid));
            $wpdb->suppress_errors(false);
            $avgq=($q!==null&&$q!=='')?(float)$q:null;
        }
        $rows[]=['id'=>$cid,'title'=>get_the_title($cid),'enrolled'=>$n,'not'=>max(0,$n-$st),'prog'=>max(0,$st-$co),'done'=>$co,'avgq'=>$avgq,'ttc'=>$ttc?(int)round(array_sum($ttc)/count($ttc)):null,'spent'=>$spent?(int)round(array_sum($spent)/count($spent)):null,'pct'=>lddash_pct($co,$n)];
    }
    return $cache[$ck]=$rows;
}

/**
 * Pending assignments and ungraded essays [assignments, essays] (leaders: only their learners).
 */
function lddash_pending_counts(){
    $scope=lddash_is_admin()?null:lddash_scope_ids(); if($scope!==null&&!$scope) return [0,0]; $a=$e=0;
    if(post_type_exists('sfwd-assignment')){
        $q=['post_type'=>'sfwd-assignment','post_status'=>'any','posts_per_page'=>1,'fields'=>'ids','meta_query'=>['relation'=>'OR',['key'=>'approval_status','compare'=>'NOT EXISTS'],['key'=>'approval_status','value'=>'1','compare'=>'!=']]];
        if($scope!==null) $q['author__in']=$scope; $w=new WP_Query($q); $a=(int)$w->found_posts;
    }
    if(post_type_exists('sfwd-essays')){
        $q=['post_type'=>'sfwd-essays','post_status'=>'not_graded','posts_per_page'=>1,'fields'=>'ids']; if($scope!==null) $q['author__in']=$scope; $w=new WP_Query($q); $e=(int)$w->found_posts;
    }
    return [$a,$e];
}

/**
 * Daily activity counts for the last $days days: access (enrolments), course completions, lessons/topics completed, quiz attempts.
 */
function lddash_activity_series($days=30,$uids=null){
    global $wpdb; $t=lddash_tbl(); $labels=[]; $keys=[]; $now=time();
    for($i=$days-1;$i>=0;$i--){ $ts=$now-$i*DAY_IN_SECONDS; $keys[]=wp_date('Y-m-d',$ts); $labels[]=wp_date('M j',$ts); }
    $s=['acc'=>array_fill(0,$days,0),'cmp'=>array_fill(0,$days,0),'les'=>array_fill(0,$days,0),'qz'=>array_fill(0,$days,0)];
    if($t&&($uids===null||$uids)){
        $off=(int)wp_timezone()->getOffset(new DateTime('now')); $in=is_array($uids)?' AND user_id IN ('.implode(',',array_map('intval',$uids)).')':'';
        $wpdb->suppress_errors(true);
        $r=(array)$wpdb->get_results($wpdb->prepare("SELECT DATE(DATE_ADD('1970-01-01',INTERVAL activity_updated+%d SECOND)) d, activity_type ty, activity_status st, COUNT(*) n FROM $t WHERE activity_updated>=%d AND activity_type IN ('access','course','lesson','topic','quiz') $in GROUP BY d,ty,st",$off,$now-$days*DAY_IN_SECONDS));
        $wpdb->suppress_errors(false); $idx=array_flip($keys);
        foreach($r as $x){
            if(!isset($idx[$x->d])) continue; $i=$idx[$x->d];
            if($x->ty==='access') $s['acc'][$i]+=(int)$x->n; elseif($x->ty==='quiz') $s['qz'][$i]+=(int)$x->n;
            elseif($x->ty==='course'&&(int)$x->st===1) $s['cmp'][$i]+=(int)$x->n; elseif(in_array($x->ty,['lesson','topic'],true)&&(int)$x->st===1) $s['les'][$i]+=(int)$x->n;
        }
    }
    return [$labels,$s];
}

/**
 * Inline SVG line chart (no JS library needed). $series = [ name => ['color'=>css color, 'data'=>[...]] ].
 */
function lddash_svg_lines($labels,$series,$w=640,$h=230){
    $n=count($labels); if(!$n) return ''; $pl=38;$pr=12;$pt=12;$pb=28; $iw=$w-$pl-$pr; $ih=$h-$pt-$pb; $max=1;
    foreach($series as $s){ if($s['data']) $max=max($max,max($s['data'])); }
    $step=pow(10,floor(log10($max))); $top=ceil($max/$step)*$step; if($top/$step<3){ $step/=2; $top=ceil($max/$step)*$step; } if($step<1){ $step=1; $top=max(1,(int)ceil($max)); }
    $x=function($i) use($n,$pl,$iw){ return $pl+($n>1?$iw*$i/($n-1):$iw/2); }; $y=function($v) use($pt,$ih,$top){ return $pt+$ih-($v/$top)*$ih; };
    $o='<svg class="ld-svg" viewBox="0 0 '.$w.' '.$h.'" role="img" preserveAspectRatio="xMidYMid meet">';
    for($v=0;$v<=$top+0.001;$v+=$step){ $yy=round($y($v),1); $o.='<line x1="'.$pl.'" x2="'.($w-$pr).'" y1="'.$yy.'" y2="'.$yy.'" class="ld-gl"/><text x="'.($pl-6).'" y="'.($yy+4).'" text-anchor="end" class="ld-gt">'.(int)$v.'</text>'; }
    $every=max(1,(int)ceil($n/7)); for($i=0;$i<$n;$i+=$every) $o.='<text x="'.round($x($i),1).'" y="'.($h-8).'" text-anchor="middle" class="ld-gt">'.esc_html($labels[$i]).'</text>';
    foreach($series as $nm=>$s){
        $pts=[]; foreach($s['data'] as $i=>$v) $pts[]=round($x($i),1).','.round($y($v),1);
        $o.='<polyline fill="none" stroke-width="2.5" stroke-linejoin="round" stroke-linecap="round" style="stroke:'.esc_attr($s['color']).'" points="'.implode(' ',$pts).'"/>';
        foreach($s['data'] as $i=>$v){ if($v>0) $o.='<circle cx="'.round($x($i),1).'" cy="'.round($y($v),1).'" r="3.2" style="fill:'.esc_attr($s['color']).'"><title>'.esc_html($nm.' · '.$labels[$i].': '.$v).'</title></circle>'; }
    }
    return $o.'</svg>';
}

/** Circular progress ring (SVG). */
function lddash_ring($pct,$size=84){
    $pct=max(0,min(100,(int)$pct)); $c=2*M_PI*34; $off=$c*(1-$pct/100);
    return '<svg class="ld-ring" width="'.$size.'" height="'.$size.'" viewBox="0 0 84 84" role="img"><circle cx="42" cy="42" r="34" fill="none" stroke-width="9" style="stroke:var(--ld-border)"/><circle cx="42" cy="42" r="34" fill="none" stroke-width="9" stroke-linecap="round" stroke-dasharray="'.number_format($c,2,'.','').'" stroke-dashoffset="'.number_format($off,2,'.','').'" transform="rotate(-90 42 42)" style="stroke:var(--ld-primary)"/><text x="42" y="47" text-anchor="middle" class="ld-rt">'.$pct.'%</text></svg>';
}

/** Donut with 3 segments (not started / in progress / completed) built with a CSS conic-gradient. */
function lddash_status_donut($not,$prog,$done,$label=''){
    $t=max(1,$not+$prog+$done); $d=round($done/$t*100,2); $p=round($prog/$t*100,2);
    $bg='conic-gradient(var(--ld-success) 0 '.$d.'%,var(--ld-warning) '.$d.'% '.($d+$p).'%,var(--ld-border) '.($d+$p).'% 100%)';
    return '<div class="ld-donutw"><div class="ld-donut" style="background:'.$bg.'"><span>'.lddash_pct($done,$not+$prog+$done).'%</span></div><div class="ld-legend"><div><i style="background:var(--ld-success)"></i> ' . esc_html__('Completed:', 'ld-pro-dashboard') . ' <b>'.(int)$done.'</b></div><div><i style="background:var(--ld-warning)"></i> ' . esc_html__('In progress:', 'ld-pro-dashboard') . ' <b>'.(int)$prog.'</b></div><div><i style="background:var(--ld-border)"></i> ' . esc_html__('Not started:', 'ld-pro-dashboard') . ' <b>'.(int)$not.'</b></div>'.($label?'<small>'.esc_html($label).'</small>':'').'</div></div>';
}

/**
 * ProPanel-style overview block shown at the top of the admin / leader dashboard (totals, activity chart, most completed courses).
 */
function lddash_overview_block(){
    $uid=get_current_user_id(); $ck='lddash_ov_'.$uid; $hit=get_transient($ck); if(is_string($hit)&&$hit!=='') return $hit;
    $f=lddash_rf_empty(); $rows=lddash_rep_course_rows($f); $scope=lddash_is_admin()?null:lddash_scope_ids();
    if(lddash_is_admin()){ $cu=count_users(); $tu=(int)$cu['total_users']; } else $tu=count($scope);
    list($pa,$pe)=lddash_pending_counts(); list($lab,$sr)=lddash_activity_series(30,$scope);
    $chart=lddash_svg_lines($lab,['Enrolments'=>['color'=>'var(--ld-primary)','data'=>$sr['acc']],'Completions'=>['color'=>'var(--ld-success)','data'=>$sr['cmp']],'Lessons done'=>['color'=>'var(--ld-accent)','data'=>$sr['les']],'Quizzes'=>['color'=>'var(--ld-warning)','data'=>$sr['qz']]]);
    $legend='<div class="ld-lg"><span><i style="background:var(--ld-primary)"></i>' . esc_html__('Enrolments', 'ld-pro-dashboard') . '</span><span><i style="background:var(--ld-success)"></i>' . esc_html__('Completions', 'ld-pro-dashboard') . '</span><span><i style="background:var(--ld-accent)"></i>' . esc_html__('Lessons done', 'ld-pro-dashboard') . '</span><span><i style="background:var(--ld-warning)"></i>' . esc_html__('Quizzes', 'ld-pro-dashboard') . '</span></div>';
    $lists=['most'=>$rows,'least'=>array_values(array_filter($rows,function($r){ return $r['enrolled']>0; })),'enrol'=>$rows];
    usort($lists['most'],function($a,$b){ return $b['done']<=>$a['done']; }); usort($lists['least'],function($a,$b){ return $a['pct']<=>$b['pct']; }); usort($lists['enrol'],function($a,$b){ return $b['enrolled']<=>$a['enrolled']; });
    $rings=''; $first=true;
    foreach(['most'=>__('Most completed courses', 'ld-pro-dashboard'),'least'=>__('Least completed courses', 'ld-pro-dashboard'),'enrol'=>__('Most enrolled courses', 'ld-pro-dashboard')] as $k=>$lbl){
        $h=''; foreach(array_slice($lists[$k],0,3) as $r) $h.='<div class="ld-rg">'.lddash_ring($r['pct'],72).'<div><strong>'.esc_html($r['title']).'</strong><small>'.esc_html(sprintf(__('%1$s of %2$s completed', 'ld-pro-dashboard'),$r['done'],$r['enrolled'])).'</small></div></div>';
        $rings.='<div class="ld-swap" data-k="'.$k.'"'.($first?'':' style="display:none"').'>'.($h?:lddash_empty(__('No data yet.', 'ld-pro-dashboard'))).'</div>'; $first=false;
    }
    $o='<div class="ld-ov"><div class="ld-ovl"><div class="ld-card ld-big"><small>' . esc_html__('TOTAL COURSES', 'ld-pro-dashboard') . '</small><strong>'.count($rows).'</strong><button type="button" class="ld-btn sm ghost" data-nav="rep_courses">' . esc_html__('View report', 'ld-pro-dashboard') . '</button></div>'
        .'<div class="ld-card ld-big"><small>' . esc_html__('TOTAL USERS', 'ld-pro-dashboard') . '</small><strong>'.(int)$tu.'</strong><button type="button" class="ld-btn sm ghost" data-nav="rep_users">' . esc_html__('View report', 'ld-pro-dashboard') . '</button></div></div>'
        .'<div class="ld-card ld-ovc"><h3>' . esc_html__('Recent activities', 'ld-pro-dashboard') . ' <small>' . esc_html__('last 30 days', 'ld-pro-dashboard') . '</small></h3>'.$chart.$legend.'</div>'
        .'<div class="ld-card ld-ovr"><select class="ld-swapsel" data-swap="1"><option value="most">' . esc_html__('Most completed courses', 'ld-pro-dashboard') . '</option><option value="least">' . esc_html__('Least completed courses', 'ld-pro-dashboard') . '</option><option value="enrol">' . esc_html__('Most enrolled courses', 'ld-pro-dashboard') . '</option></select>'.$rings.'</div></div>'
        .'<div class="ld-stats sm4">'.'<div class="ld-stat t6 ld-click" data-nav="assign"><span class="ld-si">'.lddash_icon('clipboard',22).'</span><div><strong>'.$pa.'</strong><small>' . esc_html__('Pending assignments', 'ld-pro-dashboard') . '</small></div></div>'
        .'<div class="ld-stat t5 ld-click" data-nav="essays"><span class="ld-si">'.lddash_icon('edit',22).'</span><div><strong>'.$pe.'</strong><small>' . esc_html__('Essays to grade', 'ld-pro-dashboard') . '</small></div></div>'
        .'<div class="ld-stat t2 ld-click" data-nav="rep_progress"><span class="ld-si">'.lddash_icon('pie',22).'</span><div><strong>'.array_sum(array_column($rows,'done')).'</strong><small>' . esc_html__('Course completions', 'ld-pro-dashboard') . '</small></div></div>'
        .'<div class="ld-stat t3 ld-click" data-nav="rep_activity"><span class="ld-si">'.lddash_icon('activity',22).'</span><div><strong>'.array_sum($sr['acc']).' / '.array_sum($sr['les']).'</strong><small>' . esc_html__('Enrolled / lessons done (30d)', 'ld-pro-dashboard') . '</small></div></div></div>';
    set_transient($ck,$o,120); return $o;
}

/** Pagination buttons for report tables. */
function lddash_rpager($page,$total,$per){
    $pages=(int)ceil($total/max(1,$per)); if($pages<2) return '';
    $o='<div class="ld-pager">'; for($i=1;$i<=min($pages,40);$i++) $o.='<button type="button" class="'.($i==$page?'on':'').'" data-rpage="'.$i.'">'.$i.'</button>'; return $o.'</div>';
}

/** Course Report table (Enrolled / Not started / In progress / Completed / Avg quiz / Avg time to complete / Avg time spent / % complete). */
function lddash_rep_courses_html($f){
    $rows=lddash_rep_course_rows($f); if(!$rows) return lddash_empty(__('No courses found for these filters.', 'ld-pro-dashboard'));
    $en=array_sum(array_column($rows,'enrolled')); $dn=array_sum(array_column($rows,'done')); $b='';
    foreach($rows as $r){
        $b.='<tr data-s="'.esc_attr(strtolower($r['title'])).'"><td data-v="'.esc_attr(strtolower($r['title'])).'"><a href="#" class="ld-lnk" data-repc="'.$r['id'].'"><strong>'.esc_html($r['title']).'</strong></a></td><td data-v="'.$r['enrolled'].'">'.$r['enrolled'].'</td><td data-v="'.$r['not'].'">'.$r['not'].'</td><td data-v="'.$r['prog'].'">'.$r['prog'].'</td><td data-v="'.$r['done'].'">'.$r['done'].'</td>'
            .'<td data-v="'.($r['avgq']===null?-1:round($r['avgq'])).'">'.($r['avgq']===null?'—':round($r['avgq']).'%').'</td><td data-v="'.(int)$r['ttc'].'">'.($r['ttc']===null?'—':lddash_dur($r['ttc'])).'</td><td data-v="'.(int)$r['spent'].'">'.($r['spent']===null?'—':lddash_dur($r['spent'])).'</td><td data-v="'.$r['pct'].'">'.lddash_bar($r['pct']).'</td></tr>';
    }
    $th=function($l,$num=1){ return '<th data-sort="'.($num?'n':'s').'">'.$l.' <span class="ld-sa">↕</span></th>'; };
    return '<div class="ld-stats sm4">'.lddash_stat(__('Courses', 'ld-pro-dashboard'),count($rows),'book',1).lddash_stat(__('Enrolments', 'ld-pro-dashboard'),$en,'users',3).lddash_stat(__('Completed', 'ld-pro-dashboard'),$dn,'check',2).lddash_stat(__('Completion rate', 'ld-pro-dashboard'),lddash_pct($dn,$en).'%','trend',4).'</div>'
        .'<div class="ld-card"><div class="ld-toolbar ld-tb2"><input type="text" class="ld-filter" data-t="#ld-rct" placeholder="'.esc_attr__('Search courses...', 'ld-pro-dashboard').'">'.lddash_export_btns('data-do="csv_rep" data-scope="courses"').'</div>'
        .'<div class="ld-tw flat"><table class="ld-t ld-sortable" id="ld-rct"><thead><tr>'.$th(__('Course', 'ld-pro-dashboard'),0).$th(__('Enrolled', 'ld-pro-dashboard')).$th(__('Not started', 'ld-pro-dashboard')).$th(__('In progress', 'ld-pro-dashboard')).$th(__('Completed', 'ld-pro-dashboard')).$th(__('Avg quiz score', 'ld-pro-dashboard')).$th(__('Avg time to complete', 'ld-pro-dashboard')).$th(__('Avg time spent', 'ld-pro-dashboard')).$th(__('% Complete', 'ld-pro-dashboard')).'</tr></thead><tbody>'.$b.'</tbody></table></div>'
        .'<small class="ld-muted">' . esc_html__('Click a course name to see its learners. The date range filters learner activity.', 'ld-pro-dashboard') . '</small></div>';
}

/** Rows for the User Report (also used by CSV). Returns [users, total]. */
function lddash_rep_user_query($f,$per=20,$all=false){
    $scope=lddash_rep_scope($f);
    if($f['ft']||$f['tt']){
        global $wpdb; $t=lddash_tbl(); $act=[];
        if($t){ $w='1=1'.($f['ft']?' AND activity_updated>='.(int)$f['ft']:'').($f['tt']?' AND activity_updated<='.(int)$f['tt']:''); $act=array_map('intval',(array)$wpdb->get_col("SELECT DISTINCT user_id FROM $t WHERE $w LIMIT 20000")); }
        $scope=($scope===null)?$act:array_values(array_intersect($scope,$act));
    }
    if($scope!==null&&!$scope) return [[],0];
    $a=['orderby'=>'registered','order'=>'DESC','count_total'=>true,'number'=>$all?5000:$per,'paged'=>$all?1:$f['page']]; if($scope!==null) $a['include']=$scope;
    $q=new WP_User_Query($a); return [$q->get_results(),(int)$q->get_total()];
}

/** Numbers for one learner row of the User Report. */
function lddash_rep_user_stats($uid,$cid=0){
    $cs=lddash_user_courses($uid); if($cid) $cs=array_values(array_filter($cs,function($c) use($cid){ return $c['id']===(int)$cid; }));
    $no=$pr=$dn=$sum=0; foreach($cs as $c){ if($c['fin']) $dn++; elseif($c['pct']>0) $pr++; else $no++; $sum+=$c['pct']; }
    $qs=lddash_user_quizzes($uid); $qa=0; foreach($qs as $a) $qa+=(float)($a['percentage']??0);
    return ['n'=>count($cs),'not'=>$no,'prog'=>$pr,'done'=>$dn,'avg'=>$cs?(int)round($sum/count($cs)):0,'quiz'=>$qs?(int)round($qa/count($qs)):null,'last'=>lddash_last_active($uid)];
}

/** User Report table. */
function lddash_rep_users_html($f){
    list($users,$total)=lddash_rep_user_query($f,20); if(!$users) return lddash_empty(__('No learners found for these filters.', 'ld-pro-dashboard')); $b='';
    foreach($users as $u){
        $s=lddash_rep_user_stats($u->ID,$f['course']);
        $b.='<tr data-s="'.esc_attr(strtolower($u->display_name.' '.$u->user_email)).'"><td data-v="'.esc_attr(strtolower($u->display_name)).'"><div class="ld-who"><img src="'.esc_url(get_avatar_url($u->ID,['size'=>48])).'" alt=""><div><strong>'.esc_html($u->display_name).'</strong><small>'.esc_html($u->user_email).'</small></div></div></td><td data-v="'.$s['n'].'">'.$s['n'].'</td><td data-v="'.$s['not'].'">'.$s['not'].'</td><td data-v="'.$s['prog'].'">'.$s['prog'].'</td><td data-v="'.$s['done'].'">'.$s['done'].'</td><td data-v="'.$s['avg'].'">'.lddash_bar($s['avg']).'</td><td data-v="'.(int)$s['quiz'].'">'.($s['quiz']===null?'—':$s['quiz'].'%').'</td><td data-v="'.(int)$s['last'].'">'.esc_html(lddash_date($s['last'])).'</td><td class="ld-act"><button type="button" class="ld-btn sm" data-do="modal" data-m="user" data-id="'.$u->ID.'">'.lddash_icon('eye',15).esc_html__('View', 'ld-pro-dashboard') . '</button></td></tr>';
    }
    $th=function($l,$num=1){ return '<th data-sort="'.($num?'n':'s').'">'.$l.' <span class="ld-sa">↕</span></th>'; };
    return '<div class="ld-card"><div class="ld-toolbar ld-tb2"><input type="text" class="ld-filter" data-t="#ld-rut" placeholder="'.esc_attr__('Filter this page...', 'ld-pro-dashboard').'">'.lddash_export_btns('data-do="csv_rep" data-scope="users"').'</div>'
        .'<div class="ld-tw flat"><table class="ld-t ld-sortable" id="ld-rut"><thead><tr>'.$th(__('Learner', 'ld-pro-dashboard'),0).$th(__('Courses', 'ld-pro-dashboard')).$th(__('Not started', 'ld-pro-dashboard')).$th(__('In progress', 'ld-pro-dashboard')).$th(__('Completed', 'ld-pro-dashboard')).$th(__('Avg progress', 'ld-pro-dashboard')).$th(__('Avg quiz', 'ld-pro-dashboard')).$th(__('Last active', 'ld-pro-dashboard')).'<th></th></tr></thead><tbody>'.$b.'</tbody></table></div>'
        .lddash_rpager($f['page'],$total,20).'<small class="ld-muted">'.esc_html(sprintf(_n('%d learner','%d learners',(int)$total, 'ld-pro-dashboard'),$total)).'</small></div>';
}

/** Group Report table. */
function lddash_rep_groups_html($f){
    $gids=lddash_leader_groups(); if($f['group']>0) $gids=array_values(array_intersect($gids,[$f['group']])); elseif($f['group']<0) $gids=[];
    if(!$gids) return lddash_empty(__('No groups found.', 'ld-pro-dashboard')); $b=''; $i=0;
    foreach($gids as $g){
        if(++$i>60) break; $d=lddash_group_data($g); $no=$pr=$dn=0; $last=0;
        foreach($d['members'] as $m){ $last=max($last,(int)$m['last']); foreach($d['courses'] as $cid){ $p=lddash_progress($m['id'],$cid); if($p['pct']>=100) $dn++; elseif($p['pct']>0) $pr++; else $no++; } }
        $ld=array_map('lddash_uname',$d['leaders']);
        $b.='<tr data-s="'.esc_attr(strtolower($d['title'])).'"><td data-v="'.esc_attr(strtolower($d['title'])).'"><strong>'.esc_html($d['title']).'</strong><small>'.esc_html(sprintf(__('Leader: %s', 'ld-pro-dashboard'),$ld?implode(', ',$ld):'—')).'</small></td><td data-v="'.count($d['members']).'">'.count($d['members']).'</td><td data-v="'.count($d['courses']).'">'.count($d['courses']).'</td><td data-v="'.$no.'">'.$no.'</td><td data-v="'.$pr.'">'.$pr.'</td><td data-v="'.$dn.'">'.$dn.'</td><td data-v="'.$d['avg'].'">'.lddash_bar($d['avg']).'</td><td data-v="'.$last.'">'.esc_html(lddash_date($last)).'</td><td class="ld-act"><button type="button" class="ld-btn sm" data-do="modal" data-m="group" data-id="'.$g.'">' . esc_html__('Open', 'ld-pro-dashboard') . '</button><button type="button" class="ld-btn sm alt" data-do="csv" data-scope="group" data-id="'.$g.'">'.lddash_icon('download',15).esc_html__('CSV', 'ld-pro-dashboard') . '</button><button type="button" class="ld-btn sm alt" data-do="csv" data-scope="group" data-id="'.$g.'" data-fmt="xlsx">'.lddash_icon('download',15).esc_html__('Excel', 'ld-pro-dashboard') . '</button></td></tr>';
    }
    $th=function($l,$num=1){ return '<th data-sort="'.($num?'n':'s').'">'.$l.' <span class="ld-sa">↕</span></th>'; };
    return '<div class="ld-card"><div class="ld-toolbar ld-tb2"><input type="text" class="ld-filter" data-t="#ld-rgt" placeholder="'.esc_attr__('Search groups...', 'ld-pro-dashboard').'">'.lddash_export_btns('data-do="csv_rep" data-scope="groups"').'</div>'
        .'<div class="ld-tw flat"><table class="ld-t ld-sortable" id="ld-rgt"><thead><tr>'.$th(__('Group', 'ld-pro-dashboard'),0).$th(__('Learners', 'ld-pro-dashboard')).$th(__('Courses', 'ld-pro-dashboard')).$th(__('Not started', 'ld-pro-dashboard')).$th(__('In progress', 'ld-pro-dashboard')).$th(__('Completed', 'ld-pro-dashboard')).$th(__('Avg progress', 'ld-pro-dashboard')).$th(__('Last activity', 'ld-pro-dashboard')).'<th></th></tr></thead><tbody>'.$b.'</tbody></table></div><small class="ld-muted">' . esc_html__('Not started / in progress / completed count learner-course pairs inside the group.', 'ld-pro-dashboard') . '</small></div>';
}

/** Human label + pill class for one activity row. */
function lddash_act_label($r){
    $ty=$r->activity_type; $st=(int)$r->activity_status;
    if($ty==='access') return [__('Course access', 'ld-pro-dashboard'),'info'];
    if($ty==='course') return $st?[__('Course completed', 'ld-pro-dashboard'),'ok']:[__('Course started', 'ld-pro-dashboard'),'warn'];
    if($ty==='lesson') return $st?[__('Lesson completed', 'ld-pro-dashboard'),'ok']:[__('Lesson started', 'ld-pro-dashboard'),'warn'];
    if($ty==='topic') return $st?[__('Topic completed', 'ld-pro-dashboard'),'ok']:[__('Topic started', 'ld-pro-dashboard'),'warn'];
    if($ty==='quiz') return $st?[__('Quiz passed', 'ld-pro-dashboard').($r->pct!==null?' · '.round($r->pct).'%':''),'ok']:[__('Quiz attempt', 'ld-pro-dashboard').($r->pct!==null?' · '.round($r->pct).'%':''),'bad'];
    return [ucfirst($ty),'mut'];
}

/** Queries the LearnDash activity table with the report filters. Returns [total, rows]. $only_user forces a single learner (learner view). */
function lddash_rep_activity($f,$limit=25,$offset=0,$only_user=0){
    global $wpdb; $t=lddash_tbl(); if(!$t) return [0,[]]; $m=$wpdb->prefix.'learndash_user_activity_meta'; $w=[];
    $types=['course','lesson','topic','quiz','access'];
    $w[]=($f['type']&&in_array($f['type'],$types,true))?$wpdb->prepare('a.activity_type=%s',$f['type']):"a.activity_type IN ('course','lesson','topic','quiz','access')";
    if($only_user) $w[]='a.user_id='.(int)$only_user;
    else { $scope=lddash_rep_scope($f,false); if($scope!==null){ if(!$scope) return [0,[]]; $w[]='a.user_id IN ('.implode(',',array_map('intval',$scope)).')'; } }
    if($f['course']) $w[]='(a.course_id='.(int)$f['course'].' OR (a.activity_type IN (\'course\',\'access\') AND a.post_id='.(int)$f['course'].'))';
    if($f['ft']) $w[]='a.activity_updated>='.(int)$f['ft']; if($f['tt']) $w[]='a.activity_updated<='.(int)$f['tt'];
    $where=implode(' AND ',$w); $wpdb->suppress_errors(true);
    $total=(int)$wpdb->get_var("SELECT COUNT(*) FROM $t a WHERE $where");
    $rows=(array)$wpdb->get_results($wpdb->prepare("SELECT a.activity_id,a.user_id,a.post_id,a.course_id,a.activity_type,a.activity_status,a.activity_started,a.activity_completed,a.activity_updated,(SELECT activity_meta_value FROM $m WHERE activity_id=a.activity_id AND activity_meta_key='percentage' LIMIT 1) pct FROM $t a WHERE $where ORDER BY a.activity_updated DESC LIMIT %d OFFSET %d",$limit,$offset));
    $wpdb->suppress_errors(false); return [$total,$rows];
}

/** Activity Report table. */
function lddash_rep_activity_html($f){
    list($total,$rows)=lddash_rep_activity($f,25,($f['page']-1)*25); if(!$rows) return lddash_empty(__('No activity found for these filters.', 'ld-pro-dashboard')); $b='';
    foreach($rows as $r){
        list($lbl,$cls)=lddash_act_label($r); $cid=$r->course_id?:(in_array($r->activity_type,['course','access'],true)?$r->post_id:0);
        $b.='<tr><td><strong>'.esc_html(lddash_uname($r->user_id)).'</strong></td><td><span class="ld-pill '.$cls.'">'.esc_html($lbl).'</span></td><td>'.esc_html(get_the_title($r->post_id)?:'—').'</td><td>'.esc_html($cid?get_the_title($cid):'—').'</td><td>'.esc_html($r->activity_updated?wp_date(get_option('date_format').' H:i',(int)$r->activity_updated):'—').'</td></tr>';
    }
    return '<div class="ld-card"><div class="ld-toolbar ld-tb2"><span class="ld-muted">'.esc_html(sprintf(_n('%d event','%d events',(int)$total, 'ld-pro-dashboard'),$total)).'</span>'.lddash_export_btns('data-do="csv_rep" data-scope="activity"').'</div><div class="ld-tw flat"><table class="ld-t"><thead><tr><th>' . esc_html__('Learner', 'ld-pro-dashboard') . '</th><th>' . esc_html__('Activity', 'ld-pro-dashboard') . '</th><th>' . esc_html__('Item', 'ld-pro-dashboard') . '</th><th>' . esc_html__('Course', 'ld-pro-dashboard') . '</th><th>' . esc_html__('When', 'ld-pro-dashboard') . '</th></tr></thead><tbody>'.$b.'</tbody></table></div>'.lddash_rpager($f['page'],$total,25).'</div>';
}

/** Progress charts: overall donut + one stacked bar per course. */
function lddash_rep_progress_html($f){
    $rows=lddash_rep_course_rows($f); if(!$rows) return lddash_empty(__('No courses found for these filters.', 'ld-pro-dashboard'));
    $no=array_sum(array_column($rows,'not')); $pr=array_sum(array_column($rows,'prog')); $dn=array_sum(array_column($rows,'done')); $bars='';
    foreach($rows as $r){ $t=max(1,$r['enrolled']); $bars.='<div class="ld-hb"><div class="ld-hbl"><span>'.esc_html($r['title']).'</span><b>'.$r['enrolled'].'</b></div><div class="ld-stk" title="'.esc_attr(sprintf(__('Completed %1$s · In progress %2$s · Not started %3$s', 'ld-pro-dashboard'),$r['done'],$r['prog'],$r['not'])).'"><i class="c" style="width:'.round($r['done']/$t*100,1).'%"></i><i class="p" style="width:'.round($r['prog']/$t*100,1).'%"></i><i class="n" style="width:'.round($r['not']/$t*100,1).'%"></i></div></div>'; }
    return '<div class="ld-grid2"><div class="ld-card"><h3>' . esc_html__('Overall status', 'ld-pro-dashboard') . '</h3>'.lddash_status_donut($no,$pr,$dn,__('Learner-course enrolments', 'ld-pro-dashboard')).'</div><div class="ld-card"><h3>' . esc_html__('Status by course', 'ld-pro-dashboard') . ' <small>' . esc_html__('completed · in progress · not started', 'ld-pro-dashboard') . '</small></h3>'.$bars.'</div></div>';
}

/** Export tab with one card per CSV. */
function lddash_rep_export_html(){
    $c=function($t,$p,$s){ return '<div class="ld-card"><h3>'.esc_html($t).'</h3><p class="ld-muted">'.esc_html($p).'</p>'.lddash_export_btns('data-do="csv_rep" data-scope="'.$s.'"','',__('Download CSV', 'ld-pro-dashboard'),__('Download Excel', 'ld-pro-dashboard')).'</div>'; };
    return '<div class="ld-grid2">'.$c(__('Course report', 'ld-pro-dashboard'),__('Enrolled, not started, in progress, completed, scores and times per course.', 'ld-pro-dashboard'),'courses').$c(__('User report', 'ld-pro-dashboard'),__('One row per learner with progress and last activity.', 'ld-pro-dashboard'),'users').$c(__('Group report', 'ld-pro-dashboard'),__('Progress summary for each group.', 'ld-pro-dashboard'),'groups').$c(__('Activity log', 'ld-pro-dashboard'),__('Course access, lesson / topic completion and quiz activity.', 'ld-pro-dashboard'),'activity')
        .'<div class="ld-card"><h3>' . esc_html__('Quiz results', 'ld-pro-dashboard') . '</h3><p class="ld-muted">' . esc_html__('All quiz attempts (leaders: only their learners).', 'ld-pro-dashboard') . '</p>'.lddash_export_btns('data-do="csv" data-scope="quizzes"','',__('Download CSV', 'ld-pro-dashboard'),__('Download Excel', 'ld-pro-dashboard')).'</div></div><small class="ld-muted">' . esc_html__('All exports use the filters above (course, group, student, dates).', 'ld-pro-dashboard') . '</small>';
}

/** Renders the body of the report page for a tab. */
function lddash_rep_body($tab,$f){
    switch($tab){
        case 'users': return lddash_rep_users_html($f);
        case 'groups': return lddash_rep_groups_html($f);
        case 'activity': return lddash_rep_activity_html($f);
        case 'progress': return lddash_rep_progress_html($f);
        case 'export': return lddash_rep_export_html();
        default: return lddash_rep_courses_html($f);
    }
}

/**
 * Report page shell: filter bar (course, group, student, dates), tabs and the body that AJAX swaps.
 */
function lddash_report_shell($tab){
    $tabs=['courses'=>__('Course report', 'ld-pro-dashboard'),'users'=>__('User report', 'ld-pro-dashboard'),'groups'=>__('Group report', 'ld-pro-dashboard'),'activity'=>__('Activity', 'ld-pro-dashboard'),'progress'=>__('Progress charts', 'ld-pro-dashboard'),'export'=>__('Export', 'ld-pro-dashboard')]; if(!isset($tabs[$tab])) $tab='courses';
    $co=['0'=>__('All courses', 'ld-pro-dashboard')]; foreach(lddash_rep_course_ids(lddash_rf_empty()) as $c) $co[$c]=get_the_title($c);
    $go=['0'=>__('All groups', 'ld-pro-dashboard')]; foreach(lddash_leader_groups() as $g) $go[$g]=get_the_title($g);
    $ty=['' =>__('All activity', 'ld-pro-dashboard'),'access'=>__('Course access', 'ld-pro-dashboard'),'course'=>__('Course', 'ld-pro-dashboard'),'lesson'=>__('Lessons', 'ld-pro-dashboard'),'topic'=>__('Topics', 'ld-pro-dashboard'),'quiz'=>__('Quizzes', 'ld-pro-dashboard')];
    $fb='<form class="ld-fbar" data-tab="'.esc_attr($tab).'"><div class="ld-fgrid">'.lddash_fs(__('Course', 'ld-pro-dashboard'),'rcourse',$co).lddash_fs(__('Group', 'ld-pro-dashboard'),'rgroup',$go).lddash_f(__('Student', 'ld-pro-dashboard'),'rq','','text','placeholder="'.esc_attr__('Name or email', 'ld-pro-dashboard').'"').lddash_f(__('From', 'ld-pro-dashboard'),'rfrom','','date').lddash_f(__('To', 'ld-pro-dashboard'),'rto','','date').lddash_fs(__('Activity type', 'ld-pro-dashboard'),'rtype',$ty).'</div><div class="ld-row"><button class="ld-btn" type="submit">'.lddash_icon('filter',16).esc_html__('Apply filters', 'ld-pro-dashboard') . '</button><button class="ld-btn ghost" type="reset">' . esc_html__('Reset', 'ld-pro-dashboard') . '</button></div></form>';
    $tb='<div class="ld-ptabs">'; foreach($tabs as $k=>$l) $tb.='<button type="button" class="'.($k===$tab?'on':'').'" data-rtab="'.$k.'">'.esc_html($l).'</button>'; $tb.='</div>';
    return lddash_phead(__('Reports', 'ld-pro-dashboard'),__('Course, learner, group and activity reporting — filter, chart and export.', 'ld-pro-dashboard')).'<div class="ld-rwrap">'.$fb.$tb.'<div id="ld-rbody">'.lddash_rep_body($tab,lddash_rf_empty()).'</div></div>';
}

/** Router helper: rep_courses / rep_users / rep_groups / rep_activity / rep_progress. */
function lddash_sec_rep($tab){ return lddash_report_shell($tab); }

/* ---------- AJAX: filter reload + CSV exports ---------- */
add_filter('lddash_ajax_actions',function($a){
    $a['report_load']=function($x){
        if(!$x['priv']) wp_send_json_error(__('Permission denied.', 'ld-pro-dashboard'));
        $tab=sanitize_key($_POST['tab']??'courses'); wp_send_json_success(['html'=>lddash_rep_body($tab,lddash_rf())]);
    };
    $a['csv_rep']=function($x){
        if(!$x['priv']) wp_send_json_error(__('Permission denied.', 'ld-pro-dashboard'));
        $f=lddash_rf(); $s=sanitize_key($_POST['scope']??''); $rows=[];
        if($s==='courses'){
            $rows[]=[__('Course', 'ld-pro-dashboard'),__('Enrolled', 'ld-pro-dashboard'),__('Not started', 'ld-pro-dashboard'),__('In progress', 'ld-pro-dashboard'),__('Completed', 'ld-pro-dashboard'),__('Avg quiz score %', 'ld-pro-dashboard'),__('Avg time to complete', 'ld-pro-dashboard'),__('Avg time spent', 'ld-pro-dashboard'),__('% Complete', 'ld-pro-dashboard')];
            foreach(lddash_rep_course_rows($f) as $r) $rows[]=[$r['title'],$r['enrolled'],$r['not'],$r['prog'],$r['done'],$r['avgq']===null?'':round($r['avgq']),$r['ttc']===null?'':lddash_dur($r['ttc']),$r['spent']===null?'':lddash_dur($r['spent']),$r['pct']];
        } elseif($s==='users'){
            $rows[]=[__('Learner', 'ld-pro-dashboard'),__('Email', 'ld-pro-dashboard'),__('Courses', 'ld-pro-dashboard'),__('Not started', 'ld-pro-dashboard'),__('In progress', 'ld-pro-dashboard'),__('Completed', 'ld-pro-dashboard'),__('Avg progress %', 'ld-pro-dashboard'),__('Avg quiz %', 'ld-pro-dashboard'),__('Last active', 'ld-pro-dashboard')];
            list($us,$tot)=lddash_rep_user_query($f,20,true);
            foreach($us as $u){ $z=lddash_rep_user_stats($u->ID,$f['course']); $rows[]=[$u->display_name,$u->user_email,$z['n'],$z['not'],$z['prog'],$z['done'],$z['avg'],$z['quiz']===null?'':$z['quiz'],lddash_date($z['last'])]; }
        } elseif($s==='groups'){
            $rows[]=[__('Group', 'ld-pro-dashboard'),__('Learners', 'ld-pro-dashboard'),__('Courses', 'ld-pro-dashboard'),__('Avg progress %', 'ld-pro-dashboard')];
            foreach(lddash_leader_groups() as $g){ if($f['group']>0&&$g!==$f['group']) continue; $d=lddash_group_data($g); $rows[]=[$d['title'],count($d['members']),count($d['courses']),$d['avg']]; }
        } elseif($s==='activity'){
            $rows[]=[__('Learner', 'ld-pro-dashboard'),__('Activity', 'ld-pro-dashboard'),__('Item', 'ld-pro-dashboard'),__('Course', 'ld-pro-dashboard'),__('When', 'ld-pro-dashboard')];
            list($tot,$ar)=lddash_rep_activity($f,5000,0);
            foreach($ar as $r){ list($lbl,$c)=lddash_act_label($r); $cid=$r->course_id?:(in_array($r->activity_type,['course','access'],true)?$r->post_id:0); $rows[]=[lddash_uname($r->user_id),$lbl,get_the_title($r->post_id),$cid?get_the_title($cid):'',$r->activity_updated?wp_date('Y-m-d H:i',(int)$r->activity_updated):'']; }
        } else wp_send_json_error(__('Unknown export.', 'ld-pro-dashboard'));
        wp_send_json_success(lddash_export_payload($rows,'learndash-'.$s.'-'.gmdate('Y-m-d').'.csv'));   // CSV by default, Excel when data-fmt="xlsx"
    };
    return $a;
});
