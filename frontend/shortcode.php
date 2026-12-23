<?php
/**
 * Frontend - shortcode, asset loading and dashboard layout.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit; // Exit if accessed directly.
}

/**
 * Loads the dashboard CSS + JS (only when the shortcode is on the page).
 * Colors are added as inline CSS variables; ajax url + nonce are passed to the JS as window.LDDASH.
 */
function lddash_enqueue_assets(){
    wp_enqueue_style('lddash', LDDASH_URL.'frontend/assets/dashboard.css', [], LDDASH_VER);
    wp_add_inline_style('lddash', lddash_vars());
    wp_enqueue_script('lddash', LDDASH_URL.'frontend/assets/dashboard.js', [], LDDASH_VER, true);
    wp_localize_script('lddash', 'LDDASH', ['ajax'=>admin_url('admin-ajax.php'),'nonce'=>wp_create_nonce('lddash'),'poll'=>60,'i18n'=>['error'=>__('Error', 'ld-pro-dashboard'),'server_error'=>__('Server error.', 'ld-pro-dashboard'),'unknown'=>__('Unknown', 'ld-pro-dashboard'),'loading'=>__('Loading...', 'ld-pro-dashboard'),'network_error'=>__('Network Error', 'ld-pro-dashboard'),'no_tabs'=>__('No tabs are available for your account.', 'ld-pro-dashboard'),'close'=>__('Close', 'ld-pro-dashboard')]]);
}

/**
 * Shortcode [ld_dashboard] (optional: fullscreen="no").
 * Shows the dashboard to logged-in users; guests get a login message with a link to the login page chosen in settings.
 */
add_shortcode('ld_dashboard',function($atts){
    $a=shortcode_atts(['fullscreen'=>'yes'],$atts);
    $cfg=lddash_cfg();
    if(!lddash_ok()) return '<div class="ld-empty">' . esc_html__('LearnDash plugin is not active.', 'ld-pro-dashboard') . '</div>';
    if(!is_user_logged_in()){
        // Login link goes to the page selected in LD Dashboard > Settings (not wp-login.php), then returns to this page.
        return '<div style="padding:30px;text-align:center">'.esc_html($cfg['texts']['login_text']).' <a href="'.esc_url(lddash_login_url(get_permalink())).'">' . esc_html__('Login', 'ld-pro-dashboard') . '</a></div>';
    }
    lddash_enqueue_assets();
    return lddash_shell($a);
});

/**
 * Builds the sidebar HTML from lddash_menu(): headings become collapsible groups, items become nav buttons.
 */
function lddash_nav_html($role){
    $groups=[['k'=>'','l'=>'','closed'=>false,'items'=>[]]];
    foreach(lddash_menu($role) as $k=>$m){
        if($k[0]==='_'){ $groups[]=['k'=>$k,'l'=>$m[0],'closed'=>!empty($m[2]),'items'=>[]]; continue; }
        $groups[count($groups)-1]['items'][]='<button type="button" data-nav="'.esc_attr($k).'">'.lddash_icon($m[1],19).'<span>'.esc_html($m[0]).'</span></button>';
    }
    $o='';
    foreach($groups as $g){
        if(!$g['items']) continue;
        if($g['l']==='') { $o.=implode('',$g['items']); continue; }
        $o.='<div class="ld-ng'.($g['closed']?' closed':'').'"><button type="button" class="ld-nh" data-do="navgroup"><span>'.esc_html($g['l']).'</span>'.lddash_icon('chev',14).'</button><div class="ld-ngi">'.implode('',$g['items']).'</div></div>';
    }
    return $o;
}

/**
 * Builds the dashboard layout: sidebar (logo, user, menu, logout), top bar (title, notification bell, user) and the empty content area that AJAX fills.
 */
function lddash_shell($a){
    $role=lddash_role(); $cfg=lddash_cfg(); $u=wp_get_current_user(); $nav=lddash_nav_html($role);
    $rl=['admin'=>__('Administrator', 'ld-pro-dashboard'),'leader'=>__('Group Leader', 'ld-pro-dashboard'),'student'=>__('Learner', 'ld-pro-dashboard')][$role];
    $logo=$cfg['logo']?'<img src="'.esc_url($cfg['logo']).'" alt="">':'<span class="ld-logo">'.lddash_icon('book',20).'</span><span>'.esc_html(get_bloginfo('name')).'</span>';
    $bell=function_exists('lddash_bell_html')?lddash_bell_html($u->ID):'';
    return '<div class="lddash'.($a['fullscreen']==='yes'?' ld-full':'').'" data-role="'.$role.'" data-start="dashboard">'
        .'<aside class="ld-side"><div class="ld-brand">'.$logo.'</div><div class="ld-me"><img src="'.esc_url(get_avatar_url($u->ID,['size'=>80])).'" alt=""><div><b>'.esc_html($u->display_name).'</b><small>'.$rl.'</small></div></div>'
        .'<nav class="ld-nav">'.$nav.'</nav><div class="ld-sfoot"><a href="'.esc_url(home_url('/')).'">'.lddash_icon('home',18).esc_html__('Back to site', 'ld-pro-dashboard') . '</a><a href="'.esc_url(wp_logout_url(home_url('/'))).'">'.lddash_icon('logout',18).esc_html__('Logout', 'ld-pro-dashboard') . '</a></div></aside>'
        .'<div class="ld-overlay" data-do="menu"></div><div class="ld-main"><header class="ld-top"><button type="button" class="ld-burger" data-do="menu">'.lddash_icon('menu',20).'</button><h2 id="ld-title">' . esc_html__('Dashboard', 'ld-pro-dashboard') . '</h2><div class="ld-top-r">'.$bell.'<span>'.esc_html($u->display_name).'</span><img src="'.esc_url(get_avatar_url($u->ID,['size'=>68])).'" alt=""></div></header>'
        .'<main id="ld-view"><div class="ld-load">' . esc_html__('Loading...', 'ld-pro-dashboard') . '</div></main></div></div>';
}
