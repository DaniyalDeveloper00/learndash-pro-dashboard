<?php
/**
 * Frontend - content management from the dashboard: Courses, Lessons, Topics, Quizzes (edit), Certificates, course builder,
 * taxonomies, assignments, essays, orders and coupons (read only).
 * Admins manage everything; group leaders (if allowed in settings) manage only the content they created.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit; // Exit if accessed directly.
}

/* =====================================================================
 * Permissions + content types
 * ===================================================================== */

/** Admin, or a Group Leader when "Group Leader content access" is on in the settings. */
function lddash_can_content(){ return lddash_is_admin() || ( lddash_is_leader() && ! empty( lddash_cfg()['leader_content'] ) ); }

/** Admin can edit any post; a leader only the posts he created. */
function lddash_can_edit_post($id){
    $p=get_post($id); if(!$p) return false; if(lddash_is_admin()) return true;
    return lddash_can_content() && (int)$p->post_author===get_current_user_id();
}

/** Unslashed POST value. */
function lddash_in($k,$d=''){ return isset($_POST[$k])?wp_unslash($_POST[$k]):$d; }

/** Content types the dashboard can manage (only those registered by the active LearnDash). */
function lddash_ct_types(){
    static $t=null; if($t!==null) return $t;
    $all=['courses'=>['pt'=>'sfwd-courses','l'=>__('Course', 'ld-pro-dashboard'),'ls'=>__('Courses', 'ld-pro-dashboard'),'icon'=>'book'],'lessons'=>['pt'=>'sfwd-lessons','l'=>__('Lesson', 'ld-pro-dashboard'),'ls'=>__('Lessons', 'ld-pro-dashboard'),'icon'=>'file'],'topics'=>['pt'=>'sfwd-topic','l'=>__('Topic', 'ld-pro-dashboard'),'ls'=>__('Topics', 'ld-pro-dashboard'),'icon'=>'list'],
          'quizmgr'=>['pt'=>'sfwd-quiz','l'=>__('Quiz', 'ld-pro-dashboard'),'ls'=>__('Quizzes', 'ld-pro-dashboard'),'icon'=>'clipboard'],'questions'=>['pt'=>'sfwd-question','l'=>__('Question', 'ld-pro-dashboard'),'ls'=>__('Questions', 'ld-pro-dashboard'),'icon'=>'help'],'certtpl'=>['pt'=>'sfwd-certificates','l'=>__('Certificate', 'ld-pro-dashboard'),'ls'=>__('Certificates', 'ld-pro-dashboard'),'icon'=>'award']];
    $t=[]; foreach($all as $k=>$v){ if(post_type_exists($v['pt'])) $t[$k]=$v; } return $t;
}

/** Posts of a type as [ID => title]: all for admin, only own for leaders. */
function lddash_my_posts($pt,$max=300){
    $a=['post_type'=>$pt,'post_status'=>['publish','draft','private','pending'],'numberposts'=>$max,'orderby'=>'title','order'=>'ASC'];
    if(!lddash_is_admin()) $a['author']=get_current_user_id(); $o=[];
    foreach(get_posts($a) as $p) $o[$p->ID]=$p->post_title!==''?$p->post_title:__('(no title)', 'ld-pro-dashboard'); return $o;
}

/** Course a step (lesson / topic / quiz) belongs to (0 = none). */
function lddash_post_course($pid){ return function_exists('learndash_get_course_id')?(int)learndash_get_course_id($pid):(int)get_post_meta($pid,'course_id',true); }

/* =====================================================================
 * Course steps (lessons -> topics -> quizzes) helpers
 * Normalised tree: ['lessons'=>[ ['id'=>L,'topics'=>[ ['id'=>T,'quizzes'=>[Q]] ],'quizzes'=>[Q]] ],'quizzes'=>[Q]]
 * ===================================================================== */

/** Reads the course structure from LearnDash (course steps API) with a post-meta fallback. */
function lddash_steps_tree($cid){
    $h=null;
    if(class_exists('LDLMS_Factory_Post')){ try{ $o=LDLMS_Factory_Post::course_steps($cid); if($o&&method_exists($o,'get_steps')) $h=$o->get_steps('h'); }catch(\Throwable $e){ $h=null; } }
    $tree=['lessons'=>[],'quizzes'=>[]];
    if(is_array($h)&&(isset($h['sfwd-lessons'])||isset($h['sfwd-quiz']))){
        foreach((array)($h['sfwd-lessons']??[]) as $lid=>$l){
            $L=['id'=>(int)$lid,'topics'=>[],'quizzes'=>[]];
            foreach((array)($l['sfwd-topic']??[]) as $tid=>$t) $L['topics'][]=['id'=>(int)$tid,'quizzes'=>array_map('intval',array_keys((array)($t['sfwd-quiz']??[])))];
            $L['quizzes']=array_map('intval',array_keys((array)($l['sfwd-quiz']??[]))); $tree['lessons'][]=$L;
        }
        $tree['quizzes']=array_map('intval',array_keys((array)($h['sfwd-quiz']??[]))); return $tree;
    }
    $st=['publish','draft','private','pending']; $q=function($pt,$extra=[]) use($cid,$st){ return get_posts(['post_type'=>$pt,'post_status'=>$st,'numberposts'=>-1,'meta_key'=>'course_id','meta_value'=>$cid,'orderby'=>'menu_order','order'=>'ASC']+$extra); };
    $topics=$q('sfwd-topic'); $quizzes=$q('sfwd-quiz');
    foreach($q('sfwd-lessons') as $l){
        $L=['id'=>$l->ID,'topics'=>[],'quizzes'=>[]];
        foreach($topics as $t){ if((int)get_post_meta($t->ID,'lesson_id',true)===$l->ID) $L['topics'][]=['id'=>$t->ID,'quizzes'=>[]]; }
        foreach($quizzes as $z){ if((int)get_post_meta($z->ID,'lesson_id',true)===$l->ID) $L['quizzes'][]=$z->ID; }
        $tree['lessons'][]=$L;
    }
    foreach($quizzes as $z){ if(!(int)get_post_meta($z->ID,'lesson_id',true)) $tree['quizzes'][]=$z->ID; }
    return $tree;
}

/** Flat list of every step ID in a tree. */
function lddash_tree_ids($tree){
    $o=[]; foreach($tree['lessons'] as $L){ $o[]=$L['id']; foreach($L['topics'] as $T){ $o[]=$T['id']; foreach($T['quizzes'] as $q) $o[]=$q; } foreach($L['quizzes'] as $q) $o[]=$q; }
    foreach($tree['quizzes'] as $q) $o[]=$q; return $o;
}

/** Lesson ID that contains a step (0 = course level or not found). */
function lddash_tree_parent($tree,$id){
    foreach($tree['lessons'] as $L){ if(in_array($id,$L['quizzes'],true)) return $L['id']; foreach($L['topics'] as $T){ if($T['id']===$id||in_array($id,$T['quizzes'],true)) return $L['id']; } }
    return 0;
}

/** Returns the tree without the given step (a removed lesson takes its topics with it). */
function lddash_tree_remove($tree,$id){
    $id=(int)$id; $tree['lessons']=array_values(array_filter($tree['lessons'],function($L) use($id){ return $L['id']!==$id; }));
    $tree['quizzes']=array_values(array_diff($tree['quizzes'],[$id]));
    foreach($tree['lessons'] as $i=>$L){
        $tree['lessons'][$i]['quizzes']=array_values(array_diff($L['quizzes'],[$id]));
        $tree['lessons'][$i]['topics']=array_values(array_filter($L['topics'],function($T) use($id){ return $T['id']!==$id; }));
        foreach($tree['lessons'][$i]['topics'] as $j=>$T) $tree['lessons'][$i]['topics'][$j]['quizzes']=array_values(array_diff($T['quizzes'],[$id]));
    }
    return $tree;
}

/** Returns the tree with a step added at the end of its parent (type: lesson | topic | quiz). false when the parent lesson is missing. */
function lddash_tree_add($tree,$type,$id,$lesson=0){
    $id=(int)$id; $lesson=(int)$lesson; $tree=lddash_tree_remove($tree,$id);
    if($type==='lesson'){ $tree['lessons'][]=['id'=>$id,'topics'=>[],'quizzes'=>[]]; return $tree; }
    if($type==='topic'||$lesson){
        foreach($tree['lessons'] as $i=>$L){ if($L['id']===$lesson){ if($type==='topic') $tree['lessons'][$i]['topics'][]=['id'=>$id,'quizzes'=>[]]; else $tree['lessons'][$i]['quizzes'][]=$id; return $tree; } }
        return false;
    }
    $tree['quizzes'][]=$id; return $tree;
}

/** Moves an item one position up / down inside a list. */
function lddash_arr_move($arr,$id,$dir,$obj){
    $i=false; foreach($arr as $k=>$v){ if(($obj?$v['id']:$v)===$id){ $i=$k; break; } }
    if($i===false) return $arr; $j=$i+($dir==='up'?-1:1); if(!isset($arr[$j])) return $arr;
    $x=$arr[$i]; $arr[$i]=$arr[$j]; $arr[$j]=$x; return $arr;
}

/** Returns the tree with the step moved up / down among its siblings. */
function lddash_tree_move($tree,$id,$dir){
    $id=(int)$id; $tree['lessons']=lddash_arr_move($tree['lessons'],$id,$dir,1); $tree['quizzes']=lddash_arr_move($tree['quizzes'],$id,$dir,0);
    foreach($tree['lessons'] as $i=>$L){
        $tree['lessons'][$i]['topics']=lddash_arr_move($L['topics'],$id,$dir,1); $tree['lessons'][$i]['quizzes']=lddash_arr_move($L['quizzes'],$id,$dir,0);
        foreach($tree['lessons'][$i]['topics'] as $j=>$T) $tree['lessons'][$i]['topics'][$j]['quizzes']=lddash_arr_move($T['quizzes'],$id,$dir,0);
    }
    return $tree;
}

/**
 * Saves the tree: writes LearnDash course steps (set_steps), keeps the per-step meta (course_id / lesson_id / menu_order) in sync
 * and detaches steps that are no longer in the course. Returns false when LearnDash refuses the structure.
 */
function lddash_steps_save($cid,$tree){
    $cid=(int)$cid; $old=lddash_tree_ids(lddash_steps_tree($cid)); $new=lddash_tree_ids($tree);
    $h=['sfwd-lessons'=>[],'sfwd-quiz'=>[]];
    foreach($tree['lessons'] as $L){
        $tp=[]; foreach($L['topics'] as $T){ $tq=[]; foreach($T['quizzes'] as $q) $tq[$q]=[]; $tp[$T['id']]=['sfwd-quiz'=>$tq]; }
        $lq=[]; foreach($L['quizzes'] as $q) $lq[$q]=[]; $h['sfwd-lessons'][$L['id']]=['sfwd-topic'=>$tp,'sfwd-quiz'=>$lq];
    }
    foreach($tree['quizzes'] as $q) $h['sfwd-quiz'][$q]=[];
    $meta=function($id,$lid,$ord) use($cid){
        update_post_meta($id,'course_id',$cid); update_post_meta($id,'ld_course_'.$cid,$cid);
        if($lid) update_post_meta($id,'lesson_id',$lid); else delete_post_meta($id,'lesson_id');
        wp_update_post(['ID'=>$id,'menu_order'=>$ord]);
    };
    foreach($tree['lessons'] as $i=>$L){
        $meta($L['id'],0,$i+1);
        foreach($L['topics'] as $j=>$T){ $meta($T['id'],$L['id'],$j+1); foreach($T['quizzes'] as $k=>$q) $meta($q,$L['id'],$k+1); }
        foreach($L['quizzes'] as $j=>$q) $meta($q,$L['id'],$j+1);
    }
    foreach($tree['quizzes'] as $i=>$q) $meta($q,0,$i+1);
    foreach(array_diff($old,$new) as $rid){ delete_post_meta($rid,'course_id'); delete_post_meta($rid,'lesson_id'); delete_post_meta($rid,'ld_course_'.$cid); }
    if(class_exists('LDLMS_Factory_Post')){
        try{ $o=LDLMS_Factory_Post::course_steps($cid); if($o&&method_exists($o,'set_steps')) $o->set_steps($h); }catch(\Throwable $e){ return false; }
    }
    return true;
}

/** Attaches a lesson / topic / quiz to a course (and lesson). Returns true or an error message. $cid = 0 detaches it. */
function lddash_attach_step($pid,$type,$cid,$lid=0){
    $pid=(int)$pid; $cid=(int)$cid; $lid=(int)$lid; $old=lddash_post_course($pid);
    if($old&&$old!==$cid&&get_post_type($old)==='sfwd-courses'){ lddash_steps_save($old,lddash_tree_remove(lddash_steps_tree($old),$pid)); }
    if(!$cid) return true;
    if(get_post_type($cid)!=='sfwd-courses'||!lddash_can_edit_post($cid)) return __('You cannot add content to that course.', 'ld-pro-dashboard');
    $tree=lddash_steps_tree($cid);
    if(in_array($pid,lddash_tree_ids($tree),true)&&lddash_tree_parent($tree,$pid)===$lid) return true;
    $t2=lddash_tree_add($tree,$type,$pid,$lid); if(!$t2) return __('The selected lesson was not found in that course.', 'ld-pro-dashboard');
    return lddash_steps_save($cid,$t2)?true:__('LearnDash could not save the course steps — open the LearnDash Course Builder once.', 'ld-pro-dashboard');
}

/** Options for the "attach to" select: "course:lesson" => label (quizzes may also sit directly in the course). */
function lddash_attach_opts($quiz=false){
    $o=['0:0'=>__('— Not attached —', 'ld-pro-dashboard')];
    foreach(lddash_my_posts('sfwd-courses') as $cid=>$ct){
        if($quiz) $o[$cid.':0']=sprintf(__('Course: %s', 'ld-pro-dashboard'),$ct);
        foreach(lddash_steps_tree($cid)['lessons'] as $L) $o[$cid.':'.$L['id']]=sprintf(__('Lesson: %1$s (%2$s)', 'ld-pro-dashboard'),get_the_title($L['id']),$ct);
    }
    return $o;
}

/* =====================================================================
 * Generic list / section
 * ===================================================================== */

/** Searchable, paginated table of one content type (rows limited to own content for leaders). */
function lddash_ct_list_html($key,$q='',$page=1){
    $ty=lddash_ct_types(); if(!isset($ty[$key])) return lddash_empty(__('Not available.', 'ld-pro-dashboard')); $T=$ty[$key]; $per=20;
    $a=['post_type'=>$T['pt'],'post_status'=>['publish','draft','private','pending'],'posts_per_page'=>$per,'paged'=>max(1,(int)$page),'orderby'=>'date','order'=>'DESC'];
    if($q!=='') $a['s']=$q; if(!lddash_is_admin()) $a['author']=get_current_user_id();
    $wq=new WP_Query($a); if(!$wq->have_posts()) return lddash_empty(__('Nothing here yet.', 'ld-pro-dashboard'));
    $admin=lddash_is_admin(); $b='';
    foreach($wq->posts as $p){
        $pill=['publish'=>'ok','draft'=>'mut','private'=>'info','pending'=>'warn'][$p->post_status]??'mut';
        $extra='';
        if($key==='courses'){
            $gr=function_exists('learndash_get_course_groups')?count((array)learndash_get_course_groups($p->ID)):0; $steps=function_exists('learndash_get_course_steps_count')?(int)learndash_get_course_steps_count($p->ID):0; $pr=get_post_meta($p->ID,'_lddash_course_price',true);
            $extra='<td>'.count(lddash_course_user_ids($p->ID)).'</td><td>'.$gr.'</td><td>'.$steps.'</td><td>'.($pr!==''?esc_html(get_post_meta($p->ID,'_lddash_course_currency',true).' '.$pr):'—').'</td>';
        } elseif(in_array($key,['lessons','topics','quizmgr'],true)){ $c=lddash_post_course($p->ID); $extra='<td>'.esc_html($c?get_the_title($c):'—').'</td>'; }
        $edit=($key==='questions'||$key==='quizmgr'&&false)?'':'<button type="button" class="ld-btn sm" data-do="modal" data-m="ct" data-key="'.esc_attr($key).'" data-id="'.$p->ID.'">'.lddash_icon('edit',15).esc_html__('Edit', 'ld-pro-dashboard') . '</button>';
        $wp=($admin&&get_edit_post_link($p->ID,''))?'<a class="ld-btn sm ghost" target="_blank" href="'.esc_url(get_edit_post_link($p->ID,'')).('">' . esc_html__('LearnDash editor', 'ld-pro-dashboard') . '</a>'):'';
        $b.='<tr><td><strong>'.esc_html($p->post_title!==''?$p->post_title:__('(no title)', 'ld-pro-dashboard')).'</strong><small>'.esc_html(get_the_date('',$p)).'</small></td>'.$extra.'<td><span class="ld-pill '.$pill.'">'.esc_html(ucfirst($p->post_status)).'</span></td>'.($admin?'<td>'.esc_html(lddash_uname($p->post_author)).'</td>':'')
            .'<td class="ld-act">'.$edit.'<a class="ld-btn sm ghost" target="_blank" href="'.esc_url(get_permalink($p->ID)).'">' . esc_html__('Open', 'ld-pro-dashboard') . '</a>'.$wp.'<button type="button" class="ld-btn sm danger" data-do="ct_delete" data-key="'.esc_attr($key).'" data-id="'.$p->ID.'" data-confirm="'.esc_attr(sprintf(__('Move this %s to trash?', 'ld-pro-dashboard'),lddash_lc($T['l']))).'">'.lddash_icon('trash',15).'</button></td></tr>';
    }
    $head='<th>'.esc_html($T['l']).'</th>';
    if($key==='courses') $head.='<th>' . esc_html__('Enrolled', 'ld-pro-dashboard') . '</th><th>' . esc_html__('Groups', 'ld-pro-dashboard') . '</th><th>' . esc_html__('Steps', 'ld-pro-dashboard') . '</th><th>' . esc_html__('Price', 'ld-pro-dashboard') . '</th>'; elseif(in_array($key,['lessons','topics','quizmgr'],true)) $head.='<th>' . esc_html__('Course', 'ld-pro-dashboard') . '</th>';
    $head.='<th>' . esc_html__('Status', 'ld-pro-dashboard') . '</th>'.($admin?('<th>' . esc_html__('Author', 'ld-pro-dashboard') . '</th>'):'').'<th></th>';
    $pg=''; if($wq->max_num_pages>1){ $pg='<div class="ld-pager">'; for($i=1;$i<=min((int)$wq->max_num_pages,40);$i++) $pg.='<button type="button" class="'.($i==$page?'on':'').'" data-do="ct_list" data-key="'.esc_attr($key).'" data-page="'.$i.'">'.$i.'</button>'; $pg.='</div>'; }
    return '<div class="ld-tw flat"><table class="ld-t"><thead><tr>'.$head.'</tr></thead><tbody>'.$b.'</tbody></table></div>'.$pg.'<small class="ld-muted">'.esc_html(sprintf(__('%d total', 'ld-pro-dashboard'),(int)$wq->found_posts)).'</small>';
}

/** A full content page (header, New button, search box and the list). */
function lddash_ct_section($key){
    $ty=lddash_ct_types(); if(!isset($ty[$key])||!lddash_can_content()) return lddash_empty(__('Not available.', 'ld-pro-dashboard')); $T=$ty[$key];
    $hint=['quizmgr'=>__('Quiz settings and questions are built in the LearnDash quiz editor (button on each row). Here you can rename, publish and attach quizzes to courses.', 'ld-pro-dashboard'),'questions'=>__('Questions are created and edited in the LearnDash question editor.', 'ld-pro-dashboard'),'certtpl'=>__('Certificate content supports LearnDash shortcodes such as [usermeta field="display_name"] and [courseinfo show="course_title"].', 'ld-pro-dashboard')][$key]??'';
    $new=(!in_array($key,['quizmgr','questions'],true))?lddash_btn(sprintf(__('New %s', 'ld-pro-dashboard'),lddash_lc($T['l'])),'data-do="modal" data-m="ct" data-key="'.$key.'" data-id="0"','','plus'):((lddash_is_admin()&&$key==='quizmgr')?'<a class="ld-btn" target="_blank" href="'.esc_url(admin_url('post-new.php?post_type='.$T['pt'])).'">'.lddash_icon('plus',16).(esc_html__('New quiz (LearnDash editor)', 'ld-pro-dashboard') . '</a>'):'');
    return lddash_phead($T['ls'],sprintf(__('Create, edit and organise %s without leaving the dashboard.', 'ld-pro-dashboard'),lddash_lc($T['ls'])),$new)
        .'<div class="ld-card"><div class="ld-toolbar"><input type="text" id="ld-ctq" data-key="'.esc_attr($key).'" placeholder="'.esc_attr(sprintf(__('Search %s...', 'ld-pro-dashboard'),lddash_lc($T['ls']))).'"></div><div id="ld-ctl">'.lddash_ct_list_html($key,'',1).'</div></div>'.($hint?'<small class="ld-muted">'.esc_html($hint).'</small>':'');
}
function lddash_sec_courses(){ return lddash_ct_section('courses'); }
function lddash_sec_lessons(){ return lddash_ct_section('lessons'); }
function lddash_sec_topics(){ return lddash_ct_section('topics'); }
function lddash_sec_quizmgr(){ return lddash_ct_section('quizmgr'); }
function lddash_sec_questions(){ return lddash_ct_section('questions'); }
function lddash_sec_certtpl(){ return lddash_ct_section('certtpl'); }

/* =====================================================================
 * Generic edit form
 * ===================================================================== */

/** Taxonomy check-lists for a post type. */
function lddash_tax_boxes($pt,$id){
    $o='';
    foreach(get_object_taxonomies($pt,'objects') as $n=>$tx){
        if(!$tx->show_ui||$n==='post_format') continue; $terms=get_terms(['taxonomy'=>$n,'hide_empty'=>false,'number'=>200]); if(is_wp_error($terms)||!$terms) continue;
        $cur=$id?array_map('intval',wp_get_object_terms($id,$n,['fields'=>'ids'])):[]; $o.='<div class="ld-f"><span>'.esc_html($tx->labels->name).'</span><input type="hidden" name="taxs[]" value="'.esc_attr($n).'"><div class="ld-tgrid">';
        foreach($terms as $t) $o.='<label class="ld-chk"><input type="checkbox" name="tax['.esc_attr($n).'][]" value="'.(int)$t->term_id.'"'.(in_array((int)$t->term_id,$cur,true)?' checked':'').'> '.esc_html($t->name).'</label>';
        $o.='</div></div>';
    }
    return $o;
}

/** The edit / create form for any content type (course, lesson, topic, quiz, certificate). */
function lddash_ct_form($key,$id=0){
    $ty=lddash_ct_types(); if(!isset($ty[$key])) return lddash_empty(__('Unknown type.', 'ld-pro-dashboard')); $T=$ty[$key]; $p=$id?get_post($id):null; $gs=function($k) use($id){ return ($id&&function_exists('learndash_get_setting'))?learndash_get_setting($id,$k):''; };
    $o='<form class="ld-form" data-do="ct_save" enctype="multipart/form-data"><input type="hidden" name="key" value="'.esc_attr($key).'"><input type="hidden" name="id" value="'.(int)$id.'">';
    $o.=lddash_f(sprintf(__('%s title', 'ld-pro-dashboard'),$T['l']),'title',$p?$p->post_title:'','text','required').lddash_ft(__('Description / content (HTML allowed)', 'ld-pro-dashboard'),'content',$p?$p->post_content:'',$key==='certtpl'?12:7);
    if($key==='courses') $o.=lddash_ft(__('Short excerpt', 'ld-pro-dashboard'),'excerpt',$p?$p->post_excerpt:'',2);
    $o.='<div class="ld-fg">'.lddash_fs(__('Status', 'ld-pro-dashboard'),'status',['publish'=>__('Published', 'ld-pro-dashboard'),'draft'=>__('Draft', 'ld-pro-dashboard'),'pending'=>__('Pending review', 'ld-pro-dashboard'),'private'=>__('Private', 'ld-pro-dashboard')],$p?$p->post_status:'publish');
    if($key==='courses'){
        $acc=$gs('course_price_type'); if(!in_array($acc,['closed','open','free'],true)) $acc='closed'; $cert=['0'=>__('— No certificate —', 'ld-pro-dashboard')]+lddash_my_posts('sfwd-certificates');
        $cur=$id?get_post_meta($id,'_lddash_course_currency',true):''; if(!$cur) $cur=get_option('woocommerce_currency','USD');
        $o.=lddash_fs(__('Access mode', 'ld-pro-dashboard'),'access',['closed'=>__('Closed (only enrolled)', 'ld-pro-dashboard'),'open'=>__('Open (for everyone)', 'ld-pro-dashboard'),'free'=>__('Free (enroll button)', 'ld-pro-dashboard')],$acc).lddash_fs(__('Certificate', 'ld-pro-dashboard'),'certificate',$cert,(string)$gs('certificate'))
          .lddash_f(__('One-time price (for plans / pricing)', 'ld-pro-dashboard'),'price',$id?get_post_meta($id,'_lddash_course_price',true):'','number','min="0" step="0.01" placeholder="'.esc_attr__('e.g. 49.00', 'ld-pro-dashboard').'"').lddash_f(__('Currency code', 'ld-pro-dashboard'),'currency',$cur,'text','maxlength="3"');
    } elseif($key==='lessons'){
        $o.=lddash_fs(__('Course', 'ld-pro-dashboard'),'course',['0'=>__('— No course —', 'ld-pro-dashboard')]+lddash_my_posts('sfwd-courses'),(string)($id?lddash_post_course($id):0));
    } elseif($key==='topics'||$key==='quizmgr'){
        $tree=$id?lddash_steps_tree(lddash_post_course($id)):['lessons'=>[],'quizzes'=>[]]; $c=$id?lddash_post_course($id):0; $cur=$c.':'.($c?lddash_tree_parent($tree,$id):0);
        $o.=lddash_fs($key==='topics'?__('Lesson', 'ld-pro-dashboard'):__('Attach to', 'ld-pro-dashboard'),'attach',lddash_attach_opts($key==='quizmgr'),$cur);
    } elseif($key==='certtpl'){
        $opt=$id?get_post_meta($id,'learndash_certificate_options',true):[]; $opt=is_array($opt)?$opt:[];
        $o.=lddash_fs(__('Page size', 'ld-pro-dashboard'),'cert_fmt',['A4'=>'A4','LETTER'=>__('Letter', 'ld-pro-dashboard')],$opt['pdf_page_format']??'A4').lddash_fs(__('Orientation', 'ld-pro-dashboard'),'cert_ori',['L'=>__('Landscape', 'ld-pro-dashboard'),'P'=>__('Portrait', 'ld-pro-dashboard')],$opt['pdf_page_orientation']??'L');
    }
    $o.='</div>';
    if($key==='lessons'){ $o.='<div class="ld-fg"><label class="ld-chk"><input type="checkbox" name="assign_up" value="1" '.checked($gs('lesson_assignment_upload'),'on',false).'> ' . esc_html__('Allow assignment upload in this lesson', 'ld-pro-dashboard') . '</label><label class="ld-chk"><input type="checkbox" name="auto_appr" value="1" '.checked($gs('auto_approve_assignment'),'on',false).'> ' . esc_html__('Auto-approve assignments', 'ld-pro-dashboard') . '</label></div>'; }
    if(!in_array($key,['certtpl','questions'],true)){
        $th=$id?get_the_post_thumbnail_url($id,'medium'):'';
        $o.='<div class="ld-f"><span>' . esc_html__('Featured image', 'ld-pro-dashboard') . '</span>'.($th?'<img class="ld-thumbp" src="'.esc_url($th).'" alt="">':'').'<input type="file" name="thumb" accept="image/*">'.($th?('<label class="ld-chk"><input type="checkbox" name="rm_thumb" value="1"> ' . esc_html__('Remove current image', 'ld-pro-dashboard') . '</label>'):'').'</div>';
    }
    $o.=lddash_tax_boxes($T['pt'],$id);
    $o.='<div class="ld-row"><button class="ld-btn" type="submit">'.($id?__('Save changes', 'ld-pro-dashboard'):sprintf(__('Create %s', 'ld-pro-dashboard'),lddash_lc($T['l']))).'</button>'.($id?'<button type="button" class="ld-btn danger" data-do="ct_delete" data-key="'.esc_attr($key).'" data-id="'.$id.('" data-confirm="' . esc_attr__('Move to trash?', 'ld-pro-dashboard') . '">' . esc_html__('Delete', 'ld-pro-dashboard') . '</button>'):'').'</div></form>';
    return $o;
}

/* =====================================================================
 * Course popup (details, builder, learners, groups) - replaces the old title/description-only popup
 * ===================================================================== */

/** Course builder tab: lessons, topics, quizzes with add / attach / move / remove controls. */
function lddash_builder_html($cid){
    $tree=lddash_steps_tree($cid); $own=function($pt) use($cid){ $r=[]; foreach(lddash_my_posts($pt,150) as $id=>$t){ if(!lddash_post_course($id)) $r[$id]=$t; } return $r; };
    $ctl=function($type,$id,$first=true) use($cid){ $b=function($op,$ic,$tt) use($type,$id,$cid){ return '<button type="button" class="ld-ib" title="'.$tt.'" data-do="builder" data-op="'.$op.'" data-type="'.$type.'" data-id="'.$id.'" data-course="'.$cid.'">'.lddash_icon($ic,15).'</button>'; };
        $key=['lesson'=>'lessons','topic'=>'topics','quiz'=>'quizmgr'][$type];
        return '<span class="ld-bctl">'.$b('up','up',__('Move up', 'ld-pro-dashboard')).$b('down','down',__('Move down', 'ld-pro-dashboard')).'<button type="button" class="ld-ib" title="'.esc_attr__('Edit', 'ld-pro-dashboard').'" data-do="modal" data-m="ct" data-key="'.$key.'" data-id="'.$id.'">'.lddash_icon('edit',15).'</button>'.$b('remove','x',__('Remove from course', 'ld-pro-dashboard')).'</span>'; };
    $qrow=function($q,$cls) use($ctl){ return '<div class="ld-bi '.$cls.'"><span class="ld-bt">'.lddash_icon('clipboard',14).'</span><span class="ld-bn">'.esc_html(get_the_title($q)).' <small>' . esc_html__('Quiz', 'ld-pro-dashboard') . '</small></span>'.$ctl('quiz',$q).'</div>'; };
    $sel=function($name,$opts,$ph){ $s='<select name="'.$name.'"><option value="0">'.esc_html($ph).'</option>'; foreach($opts as $k=>$v) $s.='<option value="'.(int)$k.'">'.esc_html($v).'</option>'; return $s.'</select>'; };
    $addrow=function($label,$title_ph,$op,$par,$pick_pt,$pick_ph,$attach_op) use($cid,$sel,$own){
        $o='<div class="ld-inline ld-row"><label class="ld-f"><span>'.esc_html($label).'</span><input type="text" name="title" placeholder="'.esc_attr($title_ph).'"></label>'.lddash_btn(__('Add', 'ld-pro-dashboard'),'data-do="builder" data-op="'.$op.'" data-parent="'.(int)$par.'" data-course="'.$cid.'"','sm','plus').'</div>';
        $opts=$own($pick_pt); if($opts) $o.='<div class="ld-inline ld-row"><label class="ld-f"><span>' . esc_html__('or attach existing', 'ld-pro-dashboard') . '</span>'.$sel('pick',$opts,$pick_ph).'</label>'.lddash_btn(__('Attach', 'ld-pro-dashboard'),'data-do="builder" data-op="'.$attach_op.'" data-parent="'.(int)$par.'" data-course="'.$cid.'"','sm ghost','link').'</div>';
        return $o;
    };
    $o='<div class="ld-bld">';
    foreach($tree['lessons'] as $L){
        $o.='<div class="ld-bl"><div class="ld-bi lesson"><span class="ld-bt">'.lddash_icon('file',15).'</span><span class="ld-bn"><strong>'.esc_html(get_the_title($L['id'])).'</strong> <small>' . esc_html__('Lesson', 'ld-pro-dashboard') . '</small></span>'.$ctl('lesson',$L['id']).'</div>';
        foreach($L['topics'] as $T) $o.='<div class="ld-bi topic"><span class="ld-bt">'.lddash_icon('list',14).'</span><span class="ld-bn">'.esc_html(get_the_title($T['id'])).' <small>' . esc_html__('Topic', 'ld-pro-dashboard') . '</small></span>'.$ctl('topic',$T['id']).'</div>';
        foreach($L['quizzes'] as $q) $o.=$qrow($q,'topic');
        $o.='<details class="ld-bx"><summary>'.lddash_icon('plus',14).' '.esc_html__('Add to this lesson', 'ld-pro-dashboard').'</summary>'.$addrow(__('New topic', 'ld-pro-dashboard'),__('Topic title', 'ld-pro-dashboard'),'add_topic',$L['id'],'sfwd-topic',__('Choose a topic', 'ld-pro-dashboard'),'attach_topic');
        $qo=$own('sfwd-quiz'); if($qo) $o.='<div class="ld-inline ld-row"><label class="ld-f"><span>' . esc_html__('Attach a quiz to this lesson', 'ld-pro-dashboard') . '</span>'.$sel('pick',$qo,__('Choose a quiz', 'ld-pro-dashboard')).'</label>'.lddash_btn(__('Attach', 'ld-pro-dashboard'),'data-do="builder" data-op="attach_quiz" data-parent="'.$L['id'].'" data-course="'.$cid.'"','sm ghost','link').'</div>';
        $o.='</details></div>';
    }
    if(!$tree['lessons']) $o.=lddash_empty(__('No lessons yet — add the first one below.', 'ld-pro-dashboard'));
    foreach($tree['quizzes'] as $q) $o.=$qrow($q,'course');
    $o.='<div class="ld-bx2"><h4>' . esc_html__('Add a lesson', 'ld-pro-dashboard') . '</h4>'.$addrow(__('New lesson', 'ld-pro-dashboard'),__('Lesson title', 'ld-pro-dashboard'),'add_lesson',0,'sfwd-lessons',__('Choose a lesson', 'ld-pro-dashboard'),'attach_lesson').'</div>';
    $qo=$own('sfwd-quiz'); if($qo) $o.='<div class="ld-bx2"><h4>' . esc_html__('Attach a quiz at course level', 'ld-pro-dashboard') . '</h4><div class="ld-inline ld-row"><label class="ld-f"><span>' . esc_html__('Quiz', 'ld-pro-dashboard') . '</span>'.$sel('pick',$qo,__('Choose a quiz', 'ld-pro-dashboard')).'</label>'.lddash_btn(__('Attach', 'ld-pro-dashboard'),'data-do="builder" data-op="attach_quiz" data-parent="0" data-course="'.$cid.'"','sm ghost','link').'</div></div>';
    return $o.'<small class="ld-muted">' . esc_html__('Reorder with the arrows. New quizzes and questions are built in the LearnDash quiz editor, then attached here.', 'ld-pro-dashboard') . '</small></div>';
}

/** Course popup: Details, Builder, Learners and Groups tabs (admin sees all four, leaders Details + Builder for their own courses). */
function lddash_modal_course($id){
    if(!lddash_can_content()) return lddash_modal_err();
    $p=$id?get_post($id):null; if($id&&(!$p||$p->post_type!=='sfwd-courses'||!lddash_can_edit_post($id))) return lddash_modal_err($p?__('Permission denied.', 'ld-pro-dashboard'):__('Course not found.', 'ld-pro-dashboard'));
    $form=lddash_ct_form('courses',$id); if(!$id) return ['title'=>__('New course', 'ld-pro-dashboard'),'html'=>$form];
    $tabs=['d'=>__('Details', 'ld-pro-dashboard'),'b'=>__('Builder', 'ld-pro-dashboard')]; $panes=['d'=>$form,'b'=>lddash_builder_html($id)];
    $ids=lddash_course_user_ids($id); $rows=''; $admin=lddash_is_admin();
    foreach(array_slice($ids,0,300) as $uid){ $pr=lddash_progress($uid,$id); $rows.='<tr><td>'.esc_html(lddash_uname($uid)).'</td><td>'.lddash_bar($pr['pct']).'</td><td class="ld-act">'.($admin?'<button type="button" class="ld-btn sm danger" data-do="course_unenrol" data-user="'.$uid.'" data-course="'.$id.('" data-confirm="' . esc_attr__('Unenroll learner?', 'ld-pro-dashboard') . '">' . esc_html__('Unenroll', 'ld-pro-dashboard') . '</button>'):'').'</td></tr>'; }
    $tabs['l']=__('Learners', 'ld-pro-dashboard'); $panes['l']=($admin?lddash_picker('course_enrol',['course'=>$id]):'').'<h4 class="ld-h">'.esc_html(sprintf(__('Enrolled learners (%d)', 'ld-pro-dashboard'),count($ids))).'</h4>'.($rows?('<div class="ld-tw flat"><table class="ld-t"><thead><tr><th>' . esc_html__('Learner', 'ld-pro-dashboard') . '</th><th>' . esc_html__('Progress', 'ld-pro-dashboard') . '</th><th></th></tr></thead><tbody>').$rows.'</tbody></table></div>':lddash_empty(__('No learners enrolled.', 'ld-pro-dashboard')));
    if($admin){
        $assigned=function_exists('learndash_get_course_groups')?array_map('intval',(array)learndash_get_course_groups($id)):[]; $gl=''; $opts=[];
        foreach($assigned as $g) $gl.='<div class="ld-li"><div style="flex:1"><strong>'.esc_html(get_the_title($g)).'</strong><small>'.esc_html(sprintf(_n('%d member','%d members',count(lddash_group_users($g)), 'ld-pro-dashboard'),count(lddash_group_users($g)))).'</small></div><button type="button" class="ld-btn sm danger" data-do="course_group_remove" data-group="'.$g.'" data-course="'.$id.'">' . esc_html__('Remove', 'ld-pro-dashboard') . '</button></div>';
        foreach(lddash_all_groups() as $g){ if(!in_array($g,$assigned,true)) $opts[$g]=get_the_title($g); }
        $tabs['g']=__('Groups', 'ld-pro-dashboard'); $panes['g']='<h4 class="ld-h">'.esc_html(sprintf(__('Assigned groups (%d)', 'ld-pro-dashboard'),count($assigned))).'</h4>'.($gl?:lddash_empty(__('No group assigned.', 'ld-pro-dashboard'))).($opts?'<div class="ld-inline ld-row">'.lddash_fs(__('Add group', 'ld-pro-dashboard'),'group',$opts).lddash_btn(__('Assign', 'ld-pro-dashboard'),'data-do="course_group_add" data-course="'.$id.'"','sm').'</div>':'');
    }
    return ['title'=>$p->post_title,'html'=>lddash_tabs($tabs,$panes)];
}

/** Popup for lessons, topics, quizzes and certificates. */
add_filter('lddash_modal_ct',function($r,$id,$gid,$uid){
    $key=sanitize_key($_POST['key']??''); $ty=lddash_ct_types(); if(!isset($ty[$key])||!lddash_can_content()) return lddash_modal_err();
    if($key==='courses') return lddash_modal_course($id);
    if($id&&(!lddash_can_edit_post($id)||get_post_type($id)!==$ty[$key]['pt'])) return lddash_modal_err();
    if(!$id&&(in_array($key,['quizmgr','questions'],true)||($key==='certtpl'&&!lddash_is_admin()))) return lddash_modal_err();
    if($key==='questions') return ['title'=>get_the_title($id),'html'=>lddash_empty(__('Questions are edited in the LearnDash question editor.', 'ld-pro-dashboard')).($id&&lddash_is_admin()?'<p style="text-align:center"><a class="ld-btn" target="_blank" href="'.esc_url(get_edit_post_link($id,'')).('">' . esc_html__('Open in LearnDash editor', 'ld-pro-dashboard') . '</a></p>'):'')];
    return ['title'=>$id?get_the_title($id):sprintf(__('New %s', 'ld-pro-dashboard'),lddash_lc($ty[$key]['l'])),'html'=>lddash_ct_form($key,$id)];
},10,4);

/* =====================================================================
 * Taxonomies (sidebar tabs)
 * ===================================================================== */

/** Taxonomies attached to LearnDash content, groups and membership plans: [name => WP_Taxonomy]. */
function lddash_taxonomies(){
    static $r=null; if($r!==null) return $r; $pts=['groups','ld_membership_plan']; foreach(lddash_ct_types() as $v) $pts[]=$v['pt']; $r=[];
    foreach(get_object_taxonomies(array_filter($pts,'post_type_exists'),'objects') as $n=>$tx){ if($tx->show_ui&&$n!=='post_format') $r[$n]=$tx; }
    return $r;
}

/** Taxonomy page: list of terms with add / edit / delete. */
function lddash_sec_tax($tax){
    $all=lddash_taxonomies(); if(!lddash_is_admin()||!isset($all[$tax])) return lddash_empty(__('Not available.', 'ld-pro-dashboard')); $tx=$all[$tax];
    $terms=get_terms(['taxonomy'=>$tax,'hide_empty'=>false,'number'=>500]); $b='';
    if(!is_wp_error($terms)){ foreach($terms as $t) $b.='<tr><td><strong>'.esc_html($t->name).'</strong></td><td>'.esc_html($t->slug).'</td><td>'.esc_html(wp_trim_words($t->description,12)).'</td><td>'.(int)$t->count.'</td><td class="ld-act"><button type="button" class="ld-btn sm" data-do="modal" data-m="term" data-tax="'.esc_attr($tax).'" data-id="'.$t->term_id.'">'.lddash_icon('edit',15).esc_html__('Edit', 'ld-pro-dashboard') . '</button><button type="button" class="ld-btn sm danger" data-do="term_delete" data-tax="'.esc_attr($tax).'" data-id="'.$t->term_id.'" data-confirm="' . esc_attr__('Delete this term?', 'ld-pro-dashboard') . '">'.lddash_icon('trash',15).'</button></td></tr>'; }
    return lddash_phead($tx->labels->name,sprintf(__('Manage %s used by your learning content.', 'ld-pro-dashboard'),lddash_lc($tx->labels->name)),lddash_btn(sprintf(__('New %s', 'ld-pro-dashboard'),lddash_lc($tx->labels->singular_name)),'data-do="modal" data-m="term" data-tax="'.esc_attr($tax).'" data-id="0"','','plus'))
        .'<div class="ld-card"><div class="ld-toolbar"><input type="text" class="ld-filter" data-t="#ld-tx" placeholder="'.esc_attr__('Filter...', 'ld-pro-dashboard').'"></div>'.($b?('<div class="ld-tw flat"><table class="ld-t" id="ld-tx"><thead><tr><th>' . esc_html__('Name', 'ld-pro-dashboard') . '</th><th>' . esc_html__('Slug', 'ld-pro-dashboard') . '</th><th>' . esc_html__('Description', 'ld-pro-dashboard') . '</th><th>' . esc_html__('Count', 'ld-pro-dashboard') . '</th><th></th></tr></thead><tbody>').$b.'</tbody></table></div>':lddash_empty(__('No terms yet.', 'ld-pro-dashboard'))).'</div>';
}

/** Add / edit term popup. */
add_filter('lddash_modal_term',function($r,$id,$gid,$uid){
    $tax=sanitize_key($_POST['tax']??''); $all=lddash_taxonomies(); if(!lddash_is_admin()||!isset($all[$tax])) return lddash_modal_err(); $t=$id?get_term($id,$tax):null; if($id&&(!$t||is_wp_error($t))) return lddash_modal_err(__('Term not found.', 'ld-pro-dashboard'));
    $par=['0'=>__('— None —', 'ld-pro-dashboard')]; if($all[$tax]->hierarchical){ $ts=get_terms(['taxonomy'=>$tax,'hide_empty'=>false,'number'=>300]); if(!is_wp_error($ts)){ foreach($ts as $x){ if(!$t||$x->term_id!==$t->term_id) $par[$x->term_id]=$x->name; } } }
    $f='<form class="ld-form" data-do="term_save"><input type="hidden" name="tax" value="'.esc_attr($tax).'"><input type="hidden" name="id" value="'.(int)$id.'"><div class="ld-fg">'.lddash_f(__('Name', 'ld-pro-dashboard'),'name',$t?$t->name:'','text','required').lddash_f(__('Slug (optional)', 'ld-pro-dashboard'),'slug',$t?$t->slug:'').'</div>'
        .lddash_ft(__('Description', 'ld-pro-dashboard'),'description',$t?$t->description:'',3).($all[$tax]->hierarchical?lddash_fs(__('Parent', 'ld-pro-dashboard'),'parent',$par,$t?(string)$t->parent:'0'):'').'<div class="ld-row"><button class="ld-btn" type="submit">'.($id?__('Save changes', 'ld-pro-dashboard'):__('Create', 'ld-pro-dashboard')).'</button></div></form>';
    return ['title'=>$id?sprintf(__('Edit %s', 'ld-pro-dashboard'),$all[$tax]->labels->singular_name):sprintf(__('New %s', 'ld-pro-dashboard'),$all[$tax]->labels->singular_name),'html'=>$f];
},10,4);

/* =====================================================================
 * Assignments, essays, orders, coupons
 * ===================================================================== */

/** First registered post type from a list of candidates ('' if none). */
function lddash_pt_find($cands){ foreach($cands as $c){ if(post_type_exists($c)) return $c; } return ''; }

/** Approves an assignment with whichever LearnDash function this version has. */
function lddash_approve_assignment($aid,$points=null){
    $p=get_post($aid); if(!$p||$p->post_type!=='sfwd-assignment') return false;
    $uid=(int)$p->post_author; $lid=(int)get_post_meta($aid,'lesson_id',true); if(!$lid) $lid=(int)$p->post_parent; $cid=(int)get_post_meta($aid,'course_id',true);
    if($points!==null&&$points!=='') update_post_meta($aid,'points',(int)$points);
    try{
        if(function_exists('learndash_approve_assignment_by_id')){ learndash_approve_assignment_by_id($aid); return true; }
        if(function_exists('learndash_approve_assignment')){ $n=(new ReflectionFunction('learndash_approve_assignment'))->getNumberOfParameters(); if($n>=3) learndash_approve_assignment($uid,$lid,$aid); else learndash_approve_assignment($aid); return true; }
    }catch(\Throwable $e){}
    update_post_meta($aid,'approval_status',1); if(function_exists('learndash_process_mark_complete')) learndash_process_mark_complete($uid,$lid,false,$cid); do_action('learndash_assignment_approved',$aid); return true;
}

/** Assignments page (admin / leader): pending and approved uploads with approve + delete. */
function lddash_sec_assign(){
    if(!post_type_exists('sfwd-assignment')) return lddash_phead(__('Assignments', 'ld-pro-dashboard'),'').lddash_empty(__('LearnDash assignments are not available.', 'ld-pro-dashboard'));
    $scope=lddash_is_admin()?null:lddash_scope_ids(); $b='';
    if($scope===null||$scope){
        $q=['post_type'=>'sfwd-assignment','post_status'=>'any','posts_per_page'=>50,'orderby'=>'date','order'=>'DESC']; if($scope!==null) $q['author__in']=$scope; $w=new WP_Query($q);
        foreach($w->posts as $p){
            $ok=(int)get_post_meta($p->ID,'approval_status',true)===1; $lid=(int)get_post_meta($p->ID,'lesson_id',true)?:(int)$p->post_parent; $cid=(int)get_post_meta($p->ID,'course_id',true); $fl=get_post_meta($p->ID,'file_link',true); $pts=get_post_meta($p->ID,'points',true);
            $act=($ok?'':'<div class="ld-inline ld-row" style="margin:0"><input type="number" name="points" min="0" placeholder="'.esc_attr__('Points', 'ld-pro-dashboard').'" style="width:84px;padding:6px 8px;border:1px solid var(--ld-border);border-radius:8px">'.lddash_btn(__('Approve', 'ld-pro-dashboard'),'data-do="assign_approve" data-id="'.$p->ID.'"','sm','check').'</div>')
                .'<button type="button" class="ld-btn sm danger" data-do="assign_delete" data-id="'.$p->ID.'" data-confirm="' . esc_attr__('Delete this assignment?', 'ld-pro-dashboard') . '">'.lddash_icon('trash',15).'</button>';
            $b.='<tr data-status="'.($ok?'approved':'pending').'"><td><strong>'.esc_html(lddash_uname($p->post_author)).'</strong></td><td>'.esc_html($p->post_title).($fl?'<small><a class="ld-lnk" target="_blank" href="'.esc_url($fl).('">' . esc_html__('Download file', 'ld-pro-dashboard') . '</a></small>'):'').'</td><td>'.esc_html($lid?get_the_title($lid):'—').'<small>'.esc_html($cid?get_the_title($cid):'').'</small></td><td>'.esc_html(lddash_date(strtotime($p->post_date_gmt.' UTC'))).'</td><td><span class="ld-pill '.($ok?'ok':'warn').'">'.($ok?__('Approved', 'ld-pro-dashboard'):__('Pending', 'ld-pro-dashboard')).'</span>'.($pts!==''?'<small>'.esc_html(sprintf(__('%s pts', 'ld-pro-dashboard'),$pts)).'</small>':'').'</td><td class="ld-act">'.$act.'</td></tr>';
        }
    }
    return lddash_phead(__('Assignments', 'ld-pro-dashboard'),__('Review files submitted by your learners.', 'ld-pro-dashboard')).'<div class="ld-chips"><button type="button" class="on" data-filter="">' . esc_html__('All', 'ld-pro-dashboard') . '</button><button type="button" data-filter="pending">' . esc_html__('Pending', 'ld-pro-dashboard') . '</button><button type="button" data-filter="approved">' . esc_html__('Approved', 'ld-pro-dashboard') . '</button></div>'
        .'<div class="ld-card">'.($b?('<div class="ld-tw flat"><table class="ld-t"><thead><tr><th>' . esc_html__('Learner', 'ld-pro-dashboard') . '</th><th>' . esc_html__('Assignment', 'ld-pro-dashboard') . '</th><th>' . esc_html__('Lesson', 'ld-pro-dashboard') . '</th><th>' . esc_html__('Submitted', 'ld-pro-dashboard') . '</th><th>' . esc_html__('Status', 'ld-pro-dashboard') . '</th><th></th></tr></thead><tbody>').$b.'</tbody></table></div>':lddash_empty(__('No assignments found.', 'ld-pro-dashboard'))).'</div>';
}

/** Essays page (admin / leader): list with a link to the LearnDash grading screen. */
function lddash_sec_essays(){
    if(!post_type_exists('sfwd-essays')) return lddash_phead(__('Essays', 'ld-pro-dashboard'),'').lddash_empty(__('LearnDash essay questions are not available.', 'ld-pro-dashboard'));
    $scope=lddash_is_admin()?null:lddash_scope_ids(); $b='';
    if($scope===null||$scope){
        $q=['post_type'=>'sfwd-essays','post_status'=>['not_graded','graded'],'posts_per_page'=>50,'orderby'=>'date','order'=>'DESC']; if($scope!==null) $q['author__in']=$scope; $w=new WP_Query($q);
        foreach($w->posts as $p){
            $gr=$p->post_status==='graded'; $link=get_edit_post_link($p->ID,'');
            $b.='<tr data-status="'.($gr?'approved':'pending').'"><td><strong>'.esc_html(lddash_uname($p->post_author)).'</strong></td><td>'.esc_html(wp_trim_words(wp_strip_all_tags($p->post_content),14)).'</td><td>'.esc_html(lddash_date(strtotime($p->post_date_gmt.' UTC'))).'</td><td><span class="ld-pill '.($gr?'ok':'warn').'">'.($gr?__('Graded', 'ld-pro-dashboard'):__('Needs grading', 'ld-pro-dashboard')).'</span></td><td class="ld-act">'.($link?'<a class="ld-btn sm" target="_blank" href="'.esc_url($link).'">'.($gr?__('View', 'ld-pro-dashboard'):__('Grade', 'ld-pro-dashboard')).'</a>':'').'</td></tr>';
        }
    }
    return lddash_phead(__('Essays', 'ld-pro-dashboard'),__('Essay answers submitted in quizzes.', 'ld-pro-dashboard')).'<div class="ld-chips"><button type="button" class="on" data-filter="">' . esc_html__('All', 'ld-pro-dashboard') . '</button><button type="button" data-filter="pending">' . esc_html__('Needs grading', 'ld-pro-dashboard') . '</button><button type="button" data-filter="approved">' . esc_html__('Graded', 'ld-pro-dashboard') . '</button></div>'
        .'<div class="ld-card">'.($b?('<div class="ld-tw flat"><table class="ld-t"><thead><tr><th>' . esc_html__('Learner', 'ld-pro-dashboard') . '</th><th>' . esc_html__('Answer', 'ld-pro-dashboard') . '</th><th>' . esc_html__('Submitted', 'ld-pro-dashboard') . '</th><th>' . esc_html__('Status', 'ld-pro-dashboard') . '</th><th></th></tr></thead><tbody>').$b.'</tbody></table></div>':lddash_empty(__('No essays found.', 'ld-pro-dashboard'))).'</div><small class="ld-muted">' . esc_html__('Grading opens the LearnDash essay screen so quiz scores and progress are updated exactly as LearnDash expects.', 'ld-pro-dashboard') . '</small>';
}

/** Read-only list of another LearnDash post type (orders, coupons). */
function lddash_ro_section($pt,$title,$sub){
    if(!$pt) return lddash_phead($title,'').lddash_empty(__('Not available on this site.', 'ld-pro-dashboard'));
    $q=new WP_Query(['post_type'=>$pt,'post_status'=>'any','posts_per_page'=>50,'orderby'=>'date','order'=>'DESC']); $b='';
    foreach($q->posts as $p){ $lk=get_edit_post_link($p->ID,''); $b.='<tr><td><strong>'.esc_html($p->post_title?:('#'.$p->ID)).'</strong></td><td>'.esc_html(lddash_uname($p->post_author)).'</td><td><span class="ld-pill mut">'.esc_html($p->post_status).'</span></td><td>'.esc_html(lddash_date(strtotime($p->post_date_gmt.' UTC'))).'</td><td class="ld-act">'.($lk?'<a class="ld-btn sm ghost" target="_blank" href="'.esc_url($lk).('">' . esc_html__('Open', 'ld-pro-dashboard') . '</a>'):'').'</td></tr>'; }
    return lddash_phead($title,$sub).'<div class="ld-card">'.($b?('<div class="ld-tw flat"><table class="ld-t"><thead><tr><th>' . esc_html__('Title', 'ld-pro-dashboard') . '</th><th>' . esc_html__('User', 'ld-pro-dashboard') . '</th><th>' . esc_html__('Status', 'ld-pro-dashboard') . '</th><th>' . esc_html__('Date', 'ld-pro-dashboard') . '</th><th></th></tr></thead><tbody>').$b.'</tbody></table></div>':lddash_empty(__('Nothing here yet.', 'ld-pro-dashboard'))).'</div>';
}
function lddash_sec_orders(){ return lddash_ro_section(lddash_pt_find(['sfwd-transactions']),__('Orders', 'ld-pro-dashboard'),__('LearnDash orders (read only).', 'ld-pro-dashboard')); }
function lddash_sec_coupons(){ return lddash_ro_section(lddash_pt_find(['sfwd-coupon','ld-coupon','sfwd-coupons']),__('Coupons', 'ld-pro-dashboard'),__('LearnDash coupons (read only).', 'ld-pro-dashboard')); }

/* =====================================================================
 * AJAX actions
 * ===================================================================== */
add_filter('lddash_ajax_actions',function($a){
    $deny=function(){ wp_send_json_error(__('Permission denied.', 'ld-pro-dashboard')); };

    // Reload one content list (search / pagination).
    $a['ct_list']=function($x) use($deny){
        $key=sanitize_key($_POST['key']??''); if(!isset(lddash_ct_types()[$key])||!lddash_can_content()) $deny();
        wp_send_json_success(['html'=>lddash_ct_list_html($key,sanitize_text_field(wp_unslash($_POST['q']??'')),absint($_POST['page']??1))]);
    };

    // Create / update a course, lesson, topic, quiz (edit only) or certificate.
    $a['ct_save']=function($x) use($deny){
        $key=sanitize_key($_POST['key']??''); $ty=lddash_ct_types(); if(!isset($ty[$key])) wp_send_json_error(__('Unknown type.', 'ld-pro-dashboard')); $T=$ty[$key]; $id=absint($_POST['id']??0);
        if($id){ if(!lddash_can_edit_post($id)||get_post_type($id)!==$T['pt']) $deny(); }
        else { if(!lddash_can_content()||in_array($key,['quizmgr','questions'],true)||($key==='certtpl'&&!lddash_is_admin())) $deny(); }
        $title=trim(sanitize_text_field(lddash_in('title'))); if($title==='') wp_send_json_error(__('Title is required.', 'ld-pro-dashboard'));
        $st=in_array($_POST['status']??'',['publish','draft','pending','private'],true)?$_POST['status']:'publish';
        $arr=['post_type'=>$T['pt'],'post_title'=>wp_slash($title),'post_content'=>wp_slash(wp_kses_post(lddash_in('content'))),'post_status'=>$st];
        if($key==='courses') $arr['post_excerpt']=wp_slash(sanitize_textarea_field(lddash_in('excerpt')));
        if($id){ $arr['ID']=$id; $r=wp_update_post($arr,true); } else { $arr['post_author']=get_current_user_id(); $r=wp_insert_post($arr,true); }
        if(is_wp_error($r)) wp_send_json_error($r->get_error_message()); $r=(int)$r; $err='';
        // featured image
        if(!empty($_FILES['thumb']['name'])){
            $ft=wp_check_filetype(sanitize_file_name($_FILES['thumb']['name']));
            if(strpos((string)$ft['type'],'image/')===0){ require_once ABSPATH.'wp-admin/includes/image.php'; require_once ABSPATH.'wp-admin/includes/file.php'; require_once ABSPATH.'wp-admin/includes/media.php'; $aid=media_handle_upload('thumb',$r); if(is_wp_error($aid)) $err=$aid->get_error_message(); else set_post_thumbnail($r,$aid); } else $err=__('Featured image must be an image file.', 'ld-pro-dashboard');
        } elseif(!empty($_POST['rm_thumb'])) delete_post_thumbnail($r);
        // type specific settings
        if($key==='courses'){
            $acc=in_array($_POST['access']??'',['closed','open','free'],true)?$_POST['access']:'closed';
            if(function_exists('learndash_update_setting')){ learndash_update_setting($r,'course_price_type',$acc); learndash_update_setting($r,'certificate',absint($_POST['certificate']??0)); }
            $pr=trim(sanitize_text_field(lddash_in('price'))); if($pr===''||!is_numeric($pr)) delete_post_meta($r,'_lddash_course_price'); else update_post_meta($r,'_lddash_course_price',number_format((float)$pr,2,'.',''));
            $cu=strtoupper(substr(preg_replace('/[^A-Za-z]/','',sanitize_text_field(lddash_in('currency'))),0,3)); if($cu) update_post_meta($r,'_lddash_course_currency',$cu);
        } elseif($key==='lessons'){
            if(function_exists('learndash_update_setting')){ learndash_update_setting($r,'lesson_assignment_upload',!empty($_POST['assign_up'])?'on':''); learndash_update_setting($r,'auto_approve_assignment',!empty($_POST['auto_appr'])?'on':''); }
            $res=lddash_attach_step($r,'lesson',absint($_POST['course']??0),0); if($res!==true) $err=$res;
        } elseif($key==='topics'||$key==='quizmgr'){
            $pp=array_pad(explode(':',(string)($_POST['attach']??'0:0')),2,0); $res=lddash_attach_step($r,$key==='topics'?'topic':'quiz',absint($pp[0]),absint($pp[1])); if($res!==true) $err=$res;
        } elseif($key==='certtpl'){
            update_post_meta($r,'learndash_certificate_options',['pdf_page_format'=>in_array($_POST['cert_fmt']??'',['A4','LETTER'],true)?$_POST['cert_fmt']:'A4','pdf_page_orientation'=>(($_POST['cert_ori']??'L')==='P')?'P':'L']);
        }
        // taxonomies
        foreach((array)($_POST['taxs']??[]) as $tn){
            $tn=sanitize_key($tn); if(!taxonomy_exists($tn)||!is_object_in_taxonomy($T['pt'],$tn)) continue;
            $ids=array_map('absint',(array)($_POST['tax'][$tn]??[])); wp_set_object_terms($r,$ids,$tn);
        }
        if($err) wp_send_json_error(sprintf(__('Saved, but: %s', 'ld-pro-dashboard'),$err));
        if($id) wp_send_json_success(['msg'=>sprintf(__('%s saved', 'ld-pro-dashboard'),$T['l'])]);
        if($key==='courses') wp_send_json_success(['msg'=>__('Course created', 'ld-pro-dashboard'),'open'=>['m'=>'course','id'=>$r]]);
        wp_send_json_success(['msg'=>sprintf(__('%s created', 'ld-pro-dashboard'),$T['l']),'close'=>true]);
    };

    // Move a content item to the trash (also removes it from its course).
    $a['ct_delete']=function($x) use($deny){
        $id=absint($_POST['id']??0); if(!$id||!lddash_can_edit_post($id)) $deny(); $pt=get_post_type($id); $ok=false; foreach(lddash_ct_types() as $v){ if($v['pt']===$pt) $ok=true; } if(!$ok) $deny();
        $c=($pt!=='sfwd-courses')?lddash_post_course($id):0; if($c&&get_post_type($c)==='sfwd-courses') lddash_steps_save($c,lddash_tree_remove(lddash_steps_tree($c),$id));
        wp_trash_post($id); wp_send_json_success(['msg'=>__('Moved to trash', 'ld-pro-dashboard'),'close'=>true]);
    };

    // Course builder: add / attach / remove / move lessons, topics and quizzes.
    $a['builder']=function($x) use($deny){
        $cid=$x['cid']; if(!$cid||get_post_type($cid)!=='sfwd-courses'||!lddash_can_edit_post($cid)) $deny();
        $op=sanitize_key($_POST['op']??''); $id=$x['id']; $par=absint($_POST['parent']??0); $title=trim(sanitize_text_field(lddash_in('title'))); $pick=absint($_POST['pick']??0); $tree=lddash_steps_tree($cid); $t2=false; $msg=__('Updated', 'ld-pro-dashboard');
        if($op==='add_lesson'||$op==='add_topic'){
            if(!lddash_can_content()) $deny(); if($title==='') wp_send_json_error(__('Please type a title.', 'ld-pro-dashboard'));
            $nid=wp_insert_post(['post_type'=>$op==='add_lesson'?'sfwd-lessons':'sfwd-topic','post_title'=>wp_slash($title),'post_status'=>'publish','post_author'=>get_current_user_id()],true); if(is_wp_error($nid)) wp_send_json_error($nid->get_error_message());
            $t2=lddash_tree_add($tree,$op==='add_lesson'?'lesson':'topic',$nid,$par); if(!$t2) wp_send_json_error(__('Parent lesson not found.', 'ld-pro-dashboard')); $msg=$op==='add_lesson'?__('Lesson added', 'ld-pro-dashboard'):__('Topic added', 'ld-pro-dashboard');
        } elseif(in_array($op,['attach_lesson','attach_topic','attach_quiz'],true)){
            $pt=['attach_lesson'=>'sfwd-lessons','attach_topic'=>'sfwd-topic','attach_quiz'=>'sfwd-quiz'][$op]; if(!$pick||get_post_type($pick)!==$pt||!lddash_can_edit_post($pick)) wp_send_json_error(__('Please choose an item to attach.', 'ld-pro-dashboard'));
            $t2=lddash_tree_add($tree,substr($op,7),$pick,$par); if(!$t2) wp_send_json_error(__('Parent lesson not found.', 'ld-pro-dashboard')); $msg=__('Attached', 'ld-pro-dashboard');
        } elseif($op==='remove'){ if(!$id) $deny(); $t2=lddash_tree_remove($tree,$id); $msg=__('Removed from course', 'ld-pro-dashboard'); }
        elseif($op==='up'||$op==='down'){ $t2=lddash_tree_move($tree,$id,$op); $msg=__('Order updated', 'ld-pro-dashboard'); }
        else wp_send_json_error(__('Unknown action.', 'ld-pro-dashboard'));
        if(!lddash_steps_save($cid,$t2)) wp_send_json_error(__('LearnDash could not save the course steps — open the LearnDash Course Builder once and try again.', 'ld-pro-dashboard'));
        wp_send_json_success(['msg'=>$msg]);
    };

    // Assignments.
    $a['assign_approve']=function($x) use($deny){
        $id=absint($_POST['id']??0); $p=get_post($id); if(!$x['priv']||!$p||$p->post_type!=='sfwd-assignment'||!lddash_can_manage_user($p->post_author)) $deny();
        $pts=isset($_POST['points'])&&$_POST['points']!==''?absint($_POST['points']):null; if(!lddash_approve_assignment($id,$pts)) wp_send_json_error(__('Could not approve this assignment.', 'ld-pro-dashboard')); wp_send_json_success(['msg'=>__('Assignment approved', 'ld-pro-dashboard')]);
    };
    $a['assign_delete']=function($x) use($deny){
        $id=absint($_POST['id']??0); $p=get_post($id); if(!$x['priv']||!$p||$p->post_type!=='sfwd-assignment'||!lddash_can_manage_user($p->post_author)) $deny(); wp_delete_post($id,true); wp_send_json_success(['msg'=>__('Assignment deleted', 'ld-pro-dashboard')]);
    };

    // Taxonomy terms (admin only).
    $a['term_save']=function($x) use($deny){
        $tax=sanitize_key($_POST['tax']??''); $all=lddash_taxonomies(); if(!$x['admin']||!isset($all[$tax])) $deny(); $id=absint($_POST['id']??0); $name=trim(sanitize_text_field(lddash_in('name'))); if($name==='') wp_send_json_error(__('Name is required.', 'ld-pro-dashboard'));
        $args=['slug'=>sanitize_title(lddash_in('slug')),'description'=>wp_slash(sanitize_textarea_field(lddash_in('description')))]; if($all[$tax]->hierarchical) $args['parent']=absint($_POST['parent']??0);
        $r=$id?wp_update_term($id,$tax,$args+['name'=>wp_slash($name)]):wp_insert_term(wp_slash($name),$tax,$args); if(is_wp_error($r)) wp_send_json_error($r->get_error_message());
        wp_send_json_success(['msg'=>$id?__('Saved', 'ld-pro-dashboard'):__('Created', 'ld-pro-dashboard'),'close'=>true]);
    };
    $a['term_delete']=function($x) use($deny){
        $tax=sanitize_key($_POST['tax']??''); $all=lddash_taxonomies(); if(!$x['admin']||!isset($all[$tax])||!$x['id']) $deny(); $r=wp_delete_term($x['id'],$tax); if(is_wp_error($r)) wp_send_json_error($r->get_error_message()); wp_send_json_success(['msg'=>__('Deleted', 'ld-pro-dashboard')]);
    };
    return $a;
});
