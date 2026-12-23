<?php
/**
 * Frontend - small HTML helpers, permission checks and icons.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit; // Exit if accessed directly.
}

/**
 * Checks that the LearnDash plugin is active. Every dashboard feature depends on it.
 */
function lddash_ok(){ return function_exists('learndash_user_get_enrolled_courses'); }

/**
 * True if the current user is a site administrator (manage_options).
 */
function lddash_is_admin(){ return current_user_can('manage_options'); }

/**
 * True if the current user is a LearnDash Group Leader.
 */
function lddash_is_leader(){ return function_exists('learndash_is_group_leader_user') && learndash_is_group_leader_user(get_current_user_id()); }

/**
 * Returns the dashboard role of the current user: 'admin', 'leader' or 'student'. Decides which menu and screens are shown.
 */
function lddash_role(){ return lddash_is_admin()?'admin':(lddash_is_leader()?'leader':'student'); }

/**
 * Formats a unix timestamp with the site's date format. Returns a dash when empty.
 */
function lddash_date($ts){ return $ts ? wp_date(get_option('date_format'),(int)$ts) : '—'; }

/**
 * Returns a user's display name from the user ID.
 */
function lddash_uname($id){ $u=get_userdata($id); return $u?$u->display_name:'—'; }

/**
 * Lower-cases a (translated) label. Multibyte aware so accented capitals work in Spanish and other languages.
 */
function lddash_lc($s){ return function_exists('mb_strtolower') ? mb_strtolower((string)$s, 'UTF-8') : strtolower((string)$s); }

/**
 * Renders an HTML progress bar for a 0-100 percentage.
 */
function lddash_bar($p){ $p=max(0,min(100,(int)$p)); return '<div class="ld-bar"><i style="width:'.$p.'%"></i><b>'.$p.'%</b></div>'; }

/**
 * Renders a styled 'nothing to show' message box.
 */
function lddash_empty($m){ return '<div class="ld-empty">'.esc_html($m).'</div>'; }

/**
 * Renders a button. $attrs adds data-* attributes (the JS uses them for AJAX actions), $cls adds style classes, $icon adds an icon.
 */
function lddash_btn($label,$attrs='',$cls='',$icon=''){ return '<button type="button" class="ld-btn '.$cls.'" '.$attrs.'>'.($icon?lddash_icon($icon,16):'').esc_html($label).'</button>'; }

/**
 * Renders one statistic box (icon + number + label) used on the dashboard screens.
 */
function lddash_stat($label,$val,$icon,$tone=1){ return '<div class="ld-stat t'.(int)$tone.'"><span class="ld-si">'.lddash_icon($icon,22).'</span><div><strong>'.esc_html($val).'</strong><small>'.esc_html($label).'</small></div></div>'; }

/**
 * Renders the page header (title, subtitle and action buttons) at the top of each section.
 */
function lddash_phead($t,$sub='',$act=''){ return '<div class="ld-phead"><div><h1>'.esc_html($t).'</h1>'.($sub?'<p>'.esc_html($sub).'</p>':'').'</div><div class="ld-pha">'.$act.'</div></div>'; }

/**
 * Renders a labelled <input> field for forms.
 */
function lddash_f($label,$name,$val='',$type='text',$attr=''){ return '<label class="ld-f"><span>'.esc_html($label).'</span><input type="'.$type.'" name="'.esc_attr($name).'" value="'.esc_attr($val).'" '.$attr.'></label>'; }

/**
 * Renders a labelled <textarea> field for forms.
 */
function lddash_ft($label,$name,$val='',$rows=4){ return '<label class="ld-f"><span>'.esc_html($label).'</span><textarea name="'.esc_attr($name).'" rows="'.$rows.'">'.esc_textarea($val).'</textarea></label>'; }

/**
 * Renders a labelled <select> dropdown for forms.
 */
function lddash_fs($label,$name,$opts,$sel=''){
    $o='<label class="ld-f"><span>'.esc_html($label).'</span><select name="'.esc_attr($name).'">';
    foreach($opts as $k=>$v){ $o.='<option value="'.esc_attr($k).'"'.selected((string)$sel,(string)$k,false).'>'.esc_html($v).'</option>'; }
    return $o.'</select></label>';
}

/**
 * Renders an AJAX user-search box. $pdo = action to run when a user is picked, $ctx = extra data (course / group id).
 */
function lddash_picker($pdo,$ctx=[]){
    $a=''; foreach($ctx as $k=>$v) $a.=' data-'.esc_attr($k).'="'.esc_attr($v).'"';
    return '<div class="ld-pick" data-pdo="'.esc_attr($pdo).'"'.$a.'><input type="text" class="ld-pickin" placeholder="'.esc_attr__('Search user by name / email...', 'ld-pro-dashboard').'"><div class="ld-pres"></div></div>';
}

/**
 * Returns an inline SVG icon by name. Used by menu items, buttons and stat boxes.
 */
function lddash_icon($n,$s=18){
    static $i=[
     'home'=>'<path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/><polyline points="9 22 9 12 15 12 15 22"/>',
     'book'=>'<path d="M2 3h6a4 4 0 0 1 4 4v14a3 3 0 0 0-3-3H2z"/><path d="M22 3h-6a4 4 0 0 0-4 4v14a3 3 0 0 1 3-3h7z"/>',
     'users'=>'<path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/>',
     'user'=>'<path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/>',
     'layers'=>'<polygon points="12 2 2 7 12 12 22 7 12 2"/><polyline points="2 17 12 22 22 17"/><polyline points="2 12 12 17 22 12"/>',
     'chart'=>'<line x1="18" y1="20" x2="18" y2="10"/><line x1="12" y1="20" x2="12" y2="4"/><line x1="6" y1="20" x2="6" y2="14"/>',
     'award'=>'<circle cx="12" cy="8" r="7"/><polyline points="8.21 13.89 7 23 12 20 17 23 15.79 13.88"/>',
     'file'=>'<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/>',
     'shield'=>'<path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/>',
     'download'=>'<path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/>',
     'plus'=>'<line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/>',
     'menu'=>'<line x1="3" y1="12" x2="21" y2="12"/><line x1="3" y1="6" x2="21" y2="6"/><line x1="3" y1="18" x2="21" y2="18"/>',
     'logout'=>'<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/>',
     'trash'=>'<polyline points="3 6 5 6 21 6"/><path d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6"/><path d="M10 11v6"/><path d="M14 11v6"/>',
     'edit'=>'<path d="M12 20h9"/><path d="M16.5 3.5a2.121 2.121 0 0 1 3 3L7 19l-4 1 1-4z"/>',
     'check'=>'<path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/>',
     'clock'=>'<circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/>',
     'search'=>'<circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/>',
     'eye'=>'<path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/>',
     'trend'=>'<polyline points="23 6 13.5 15.5 8.5 10.5 1 18"/><polyline points="17 6 23 6 23 12"/>',
     'play'=>'<polygon points="5 3 19 12 5 21 5 3"/>',
     'list'=>'<line x1="8" y1="6" x2="21" y2="6"/><line x1="8" y1="12" x2="21" y2="12"/><line x1="8" y1="18" x2="21" y2="18"/><line x1="3" y1="6" x2="3.01" y2="6"/><line x1="3" y1="12" x2="3.01" y2="12"/><line x1="3" y1="18" x2="3.01" y2="18"/>',
     'help'=>'<circle cx="12" cy="12" r="10"/><path d="M9.09 9a3 3 0 0 1 5.83 1c0 2-3 3-3 3"/><line x1="12" y1="17" x2="12.01" y2="17"/>',
     'clipboard'=>'<path d="M16 4h2a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h2"/><rect x="8" y="2" width="8" height="4" rx="1" ry="1"/>',
     'up'=>'<polyline points="18 15 12 9 6 15"/>',
     'down'=>'<polyline points="6 9 12 15 18 9"/>',
     'x'=>'<line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/>',
     'link'=>'<path d="M10 13a5 5 0 0 0 7.54.54l3-3a5 5 0 0 0-7.07-7.07l-1.72 1.71"/><path d="M14 11a5 5 0 0 0-7.54-.54l-3 3a5 5 0 0 0 7.07 7.07l1.71-1.71"/>',
     'bell'=>'<path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.73 21a2 2 0 0 1-3.46 0"/>',
     'send'=>'<line x1="22" y1="2" x2="11" y2="13"/><polygon points="22 2 15 22 11 13 2 9 22 2"/>',
     'star'=>'<polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/>',
     'pie'=>'<path d="M21.21 15.89A10 10 0 1 1 8 2.83"/><path d="M22 12A10 10 0 0 0 12 2v10z"/>',
     'activity'=>'<polyline points="22 12 18 12 15 21 9 3 6 12 2 12"/>',
     'filter'=>'<polygon points="22 3 2 3 10 12.46 10 19 14 21 14 12.46 22 3"/>',
     'tag'=>'<path d="M20.59 13.41l-7.17 7.17a2 2 0 0 1-2.83 0L2 12V2h10l8.59 8.59a2 2 0 0 1 0 2.82z"/><line x1="7" y1="7" x2="7.01" y2="7"/>',
     'card'=>'<rect x="1" y="4" width="22" height="16" rx="2" ry="2"/><line x1="1" y1="10" x2="23" y2="10"/>',
     'key'=>'<path d="M21 2l-2 2m-7.61 7.61a5.5 5.5 0 1 1-7.78 7.78 5.5 5.5 0 0 1 7.78-7.78zm0 0L15.5 7.5m0 0l3 3L22 7l-3-3m-3.5 3.5L19 4"/>',
     'building'=>'<rect x="4" y="2" width="16" height="20" rx="2" ry="2"/><line x1="9" y1="22" x2="9" y2="18"/><line x1="15" y1="22" x2="15" y2="18"/><line x1="8" y1="6" x2="8.01" y2="6"/><line x1="12" y1="6" x2="12.01" y2="6"/><line x1="16" y1="6" x2="16.01" y2="6"/><line x1="8" y1="10" x2="8.01" y2="10"/><line x1="12" y1="10" x2="12.01" y2="10"/><line x1="16" y1="10" x2="16.01" y2="10"/><line x1="8" y1="14" x2="8.01" y2="14"/><line x1="12" y1="14" x2="12.01" y2="14"/><line x1="16" y1="14" x2="16.01" y2="14"/>',
     'chev'=>'<polyline points="9 18 15 12 9 6"/>',
     'alert'=>'<path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/>',
    ];
    return '<svg width="'.$s.'" height="'.$s.'" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'.($i[$n]??'').'</svg>';
}

