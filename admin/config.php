<?php
/**
 * Admin / shared settings reader (used by both backend and frontend).
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit; // Exit if accessed directly.
}

/**
 * Central settings loader. Reads colors, texts, logo and login page from the DB (admin settings) and merges them with safe defaults.
 */
function lddash_cfg(){
    $default_colors = [
        'primary'      => '#4f46e5',
        'primary_dark' => '#3730a3',
        'accent'       => '#06b6d4',
        'success'      => '#16a34a',
        'warning'      => '#f59e0b',
        'danger'       => '#ef4444',
        'sidebar_bg'   => '#0f172a',
        'sidebar_text' => '#cbd5e1',
        'bg'           => '#f4f6fb',
        'card'         => '#ffffff',
        'text'         => '#0f172a',
        'muted'        => '#64748b',
        'border'       => '#e2e8f0',
    ];
    $default_texts = [
        'login_text'          => __('Please login to view the dashboard.', 'ld-pro-dashboard'),
        'welcome_text'        => __('Here is your learning progress.', 'ld-pro-dashboard'),
        'empty_courses'       => __('You are not enrolled in any courses yet.', 'ld-pro-dashboard'),
        'no_quiz'             => __('No quiz attempts yet.', 'ld-pro-dashboard'),
        'course_btn_start'    => __('Start', 'ld-pro-dashboard'),
        'course_btn_continue' => __('Continue', 'ld-pro-dashboard'),
        'course_btn_review'   => __('Review', 'ld-pro-dashboard'),
    ];

    // English originals: a saved value that is still exactly the English default was never customised, so it follows the site language.
    $default_texts_en = [
        'login_text'          => 'Please login to view the dashboard.',
        'welcome_text'        => 'Here is your learning progress.',
        'empty_courses'       => 'You are not enrolled in any courses yet.',
        'no_quiz'             => 'No quiz attempts yet.',
        'course_btn_start'    => 'Start',
        'course_btn_continue' => 'Continue',
        'course_btn_review'   => 'Review',
    ];

    $saved_colors = array_filter((array) get_option('lddash_colors', []));
    $saved_texts  = array_filter((array) get_option('lddash_texts', []), function($v) {
        return $v !== '' && $v !== null;
    });

    foreach ($saved_texts as $k => $v) {
        if (isset($default_texts_en[$k]) && $v === $default_texts_en[$k]) { unset($saved_texts[$k]); }
    }

    return apply_filters('lddash_config', [
        'logo'                  => (string) get_option('lddash_logo', ''),
        'login_page'            => (int) get_option('lddash_login_page', 0),
        'colors'                => wp_parse_args($saved_colors, $default_colors),
        'texts'                 => wp_parse_args($saved_texts, $default_texts),
        'use_elementor_globals' => (bool) get_option('lddash_use_elementor_globals', false),
        'leader_content'        => (bool) get_option('lddash_leader_content', false),
        'leaderboard'           => (bool) get_option('lddash_leaderboard', false),   // Show other learners' ranking to non-admins   // Group Leaders may create / edit their own courses, lessons, topics
        'per_page'              => 20,
    ]);
}

/**
 * Turns the color settings into CSS variables (--ld-*) used by the dashboard stylesheet.
 */
function lddash_vars(){
    $cfg=lddash_cfg(); $c=$cfg['colors'];
    if(!empty($cfg['use_elementor_globals'])){
        $c['primary']='var(--e-global-color-primary,'.$c['primary'].')';
        $c['accent']='var(--e-global-color-accent,'.$c['accent'].')';
        $c['text']='var(--e-global-color-text,'.$c['text'].')';
    }
    $o='';
    foreach($c as $k=>$v){ if(strpos($v,'var(')===0||sanitize_hex_color($v)) $o.='--ld-'.str_replace('_','-',$k).':'.$v.';'; }
    return '.lddash,.ld-modal{'.$o.'}';
}

/**
 * Returns the login URL for the dashboard. Uses the login page selected in settings; falls back to the default WordPress login only if no page is selected.
 */
function lddash_login_url($redirect=''){
    $pid = (int) lddash_cfg()['login_page'];
    if ($pid && get_post_status($pid) === 'publish') {
        $url = get_permalink($pid);
        return $redirect ? add_query_arg('redirect_to', rawurlencode($redirect), $url) : $url;
    }
    return wp_login_url($redirect);
}


/**
 * Returns the list of sidebar tab keys switched OFF for a role ('admin', 'leader' or 'student').
 * Nothing saved yet = empty list = every tab is shown (same behaviour as before this feature).
 * Parent headings are stored with a leading underscore (e.g. '_rep'), child tabs by their normal key (e.g. 'rep_courses').
 */
function lddash_tabs_off($role){
    $all=(array) get_option('lddash_tabs_off', []);
    $off=isset($all[$role]) && is_array($all[$role]) ? array_map('strval',$all[$role]) : [];
    return (array) apply_filters('lddash_tabs_off', $off, $role);
}
