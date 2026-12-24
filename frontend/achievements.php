<?php
/**
 * Frontend - LearnDash Achievements add-on and points display.
 *
 * Uses the official LearnDash Achievements shortcodes so badges, earned
 * achievement details, points and leaderboard output stay compatible with
 * the installed LearnDash add-on version.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

/** Render the signed-in learner's achievements, course points and leaderboard. */
function lddash_sec_achievements() {
    $uid = get_current_user_id();
    if ( ! $uid ) {
        return lddash_empty( __('Please log in to view your achievements.', 'ld-pro-dashboard') );
    }

    $points = null;
    if ( function_exists( 'learndash_get_user_course_points' ) ) {
        $points = learndash_get_user_course_points( $uid );
    }

    // The leaderboard lists other learners' names, badges and points, so it is
    // only shown to non-admins when the site owner switches it on in settings.
    $show_board = lddash_is_admin() || ! empty( lddash_cfg()['leaderboard'] );

    $o = lddash_phead( __('Achievements', 'ld-pro-dashboard'), $show_board
        ? __('Your earned badges, achievement points and learner leaderboard.', 'ld-pro-dashboard')
        : __('Your earned badges and achievement points.', 'ld-pro-dashboard') );

    $o .= '<div class="ld-stats">';
    if ( null !== $points ) {
        $o .= lddash_stat( __('Total points', 'ld-pro-dashboard'), number_format_i18n( (int) $points ), 'award', 1 );
    }
    $o .= '</div>';

    if ( shortcode_exists( 'ld_my_achievements' ) ) {
        $o .= '<div class="ld-card lddash-achievements-card"><h3>' . esc_html__('My Achievements', 'ld-pro-dashboard') . '</h3>';
        $o .= do_shortcode( '[ld_my_achievements show_points="1"]' );
        $o .= '</div>';
    } else {
        $o .= '<div class="ld-card"><h3>' . esc_html__('My Achievements', 'ld-pro-dashboard') . '</h3>' .
            lddash_empty( __('The official LearnDash Achievements add-on is not active. Activate it to display earned badges and achievement details here.', 'ld-pro-dashboard') ) .
            '</div>';
    }

    // Core course points are shown separately as a reliable fallback when the
    // Achievements add-on shortcode is unavailable.
    if ( shortcode_exists( 'ld_user_course_points' ) ) {
        $o .= '<div class="ld-card"><h3>' . esc_html__('Course Points', 'ld-pro-dashboard') . '</h3>' . do_shortcode( '[ld_user_course_points]' ) . '</div>';
    } elseif ( null !== $points ) {
        $o .= '<div class="ld-card"><h3>' . esc_html__('Course Points', 'ld-pro-dashboard') . '</h3><p><strong>' .
            esc_html( number_format_i18n( (int) $points ) ) . '</strong> ' . esc_html__('points earned', 'ld-pro-dashboard') . '</p></div>';
    }

    if ( $show_board && shortcode_exists( 'ld_achievements_leaderboard' ) ) {
        $o .= '<div class="ld-card"><h3>' . esc_html__('Achievement Leaderboard', 'ld-pro-dashboard') . '</h3>' .
            do_shortcode( '[ld_achievements_leaderboard number="10" show_points="1"]' ) . '</div>';
    }

    return $o;
}
