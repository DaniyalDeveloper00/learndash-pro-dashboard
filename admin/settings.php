<?php
/**
 * Admin (backend) - settings page: shortcode copy box, login page selector, logo, colors and texts.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit; // Exit if accessed directly.
}

/**
 * Adds the "LD Dashboard" menu item in the wp-admin sidebar.
 */
add_action('admin_menu', function() {
    add_menu_page('LD Dashboard', 'LD Dashboard', 'manage_options', 'lddash-settings', 'lddash_settings_page', 'dashicons-welcome-widgets-menus', 56);
});

/**
 * Registers every saved option (so WordPress can save them through options.php with sanitizing).
 */
add_action('admin_init', function() {
    register_setting('lddash_settings_group', 'lddash_logo', ['sanitize_callback' => 'esc_url_raw']);
    register_setting('lddash_settings_group', 'lddash_login_page', ['sanitize_callback' => 'lddash_sanitize_login_page']);
    register_setting('lddash_settings_group', 'lddash_colors', ['sanitize_callback' => 'lddash_sanitize_colors']);
    register_setting('lddash_settings_group', 'lddash_texts', ['sanitize_callback' => 'lddash_sanitize_texts']);
    register_setting('lddash_settings_group', 'lddash_use_elementor_globals', ['sanitize_callback' => 'absint']);
    register_setting('lddash_settings_group', 'lddash_leader_content', ['sanitize_callback' => 'absint']);
    register_setting('lddash_settings_group', 'lddash_leaderboard', ['sanitize_callback' => 'absint']);
    register_setting('lddash_settings_group', 'lddash_seat_buy_url', ['sanitize_callback' => 'esc_url_raw']);
    register_setting('lddash_settings_group', 'lddash_tabs_off', ['sanitize_callback' => 'lddash_sanitize_tabs']);
});

/**
 * Sanitizes the color settings: keeps only valid hex colors.
 */
function lddash_sanitize_colors($input) {
    $out = [];
    if (is_array($input)) {
        foreach ($input as $k => $v) {
            $hex = sanitize_hex_color($v);
            if ($hex) {
                $out[sanitize_key($k)] = $hex;
            }
        }
    }
    return $out;
}

/**
 * Sanitizes the text settings: plain text only, empty values are dropped (defaults are used instead).
 */
function lddash_sanitize_texts($input) {
    $out = [];
    if (is_array($input)) {
        foreach ($input as $k => $v) {
            $val = sanitize_text_field($v);
            if ($val !== '') {
                $out[sanitize_key($k)] = $val;
            }
        }
    }
    return $out;
}

/**
 * Sanitizes the selected login page: must be an existing published page, otherwise 0 (= default WordPress login).
 */
function lddash_sanitize_login_page($input) {
    $id = absint($input);
    return ($id && get_post_status($id) === 'publish') ? $id : 0;
}

/**
 * Sanitizes the Dashboard Tabs form. The form posts the tabs that are ticked (ON); we store the ones NOT ticked (OFF),
 * so tabs added later (new post types, taxonomies, plugin updates) are visible by default.
 */
function lddash_sanitize_tabs($input) {
    $old = (array) get_option('lddash_tabs_off', []);
    if (!is_array($input)) { return $old; }
    $out = $old;
    foreach (['admin', 'leader', 'student'] as $role) {
        if (!isset($input[$role]) || !is_array($input[$role])) { continue; }
        // Only real form data carries the _marker field. WordPress runs this callback a 2nd time on the first save (add_option);
        // that already-sanitized list must be stored as is, not re-processed.
        if (!array_key_exists('_marker', $input[$role])) { $out[$role] = array_values(array_map('strval', $input[$role])); continue; }
        $on  = array_keys(array_filter($input[$role], function($v) { return (string) $v === '1'; }));
        $off = [];
        foreach (array_keys(lddash_menu_full($role)) as $key) {
            if (!in_array((string) $key, array_map('strval', $on), true)) { $off[] = (string) $key; }
        }
        $out[$role] = $off;
    }
    return $out;
}

/**
 * Renders the "Dashboard Tabs" box: for every role a list of parent tabs (groups) with their child tabs, each with an ON/OFF checkbox.
 */
function lddash_tabs_settings_ui() {
    $roles = ['admin' => __('Administrator', 'ld-pro-dashboard'), 'leader' => __('Group Leader', 'ld-pro-dashboard'), 'student' => __('Learner', 'ld-pro-dashboard')];
    ?>
    <style>
        .lddash-tabs-box{max-width:900px;background:#fff;border:1px solid #dcdcde;border-radius:6px;padding:14px 18px;margin:8px 0 20px}
        .lddash-rt-bar{display:flex;gap:6px;margin-bottom:12px;flex-wrap:wrap}
        .lddash-rt-bar .button.is-on{background:#2271b1;color:#fff;border-color:#2271b1}
        .lddash-rp{display:none}.lddash-rp.is-on{display:block}
        .lddash-tg{border:1px solid #e2e4e7;border-radius:6px;margin:10px 0;background:#fafafa}
        .lddash-tg-h{padding:9px 12px;background:#f0f0f1;border-radius:6px 6px 0 0;font-weight:600}
        .lddash-tg-c{display:grid;grid-template-columns:repeat(auto-fill,minmax(220px,1fr));gap:6px 14px;padding:10px 12px 10px 28px}
        .lddash-tg.is-off .lddash-tg-c{opacity:.4}
        .lddash-tg.is-off .lddash-tg-h{color:#787c82}
        .lddash-solo{display:grid;grid-template-columns:repeat(auto-fill,minmax(220px,1fr));gap:6px 14px;padding:4px 2px 6px}
        .lddash-tact{margin:0 0 6px}
    </style>
    <h2 class="title"><?php echo esc_html__( 'Dashboard Tabs', 'ld-pro-dashboard' ); ?></h2>
    <p class="description" style="max-width:900px"><?php echo wp_kses_post( sprintf( __( 'Choose which sidebar tabs each role can see. %1$s = the group is shown; then tick only the %2$s you want inside it. %3$s = the whole group and all its children are hidden. Tabs that are not ticked are not visible and cannot be opened.', 'ld-pro-dashboard' ), '<strong>' . esc_html__( 'Parent ON', 'ld-pro-dashboard' ) . '</strong>', '<strong>' . esc_html__( 'child tabs', 'ld-pro-dashboard' ) . '</strong>', '<strong>' . esc_html__( 'Parent OFF', 'ld-pro-dashboard' ) . '</strong>' ) ); ?></p>
    <div class="lddash-tabs-box">
        <div class="lddash-rt-bar">
            <?php $first = true; foreach ($roles as $rk => $rl) : ?>
                <button type="button" class="button lddash-rt<?php echo $first ? ' is-on' : ''; ?>" data-role="<?php echo esc_attr($rk); ?>"><?php echo esc_html($rl); ?></button>
            <?php $first = false; endforeach; ?>
        </div>
        <?php $first = true; foreach ($roles as $rk => $rl) :
            $full = lddash_menu_full($rk);
            $off  = lddash_tabs_off($rk);
            // Split into standalone tabs (before the first heading) and groups (heading + children).
            $solo = []; $groups = []; $cur = null;
            foreach ($full as $k => $m) {
                if ($k[0] === '_') { $groups[$k] = ['label' => $m[0], 'items' => []]; $cur = $k; continue; }
                if ($cur === null) { $solo[$k] = $m[0]; } else { $groups[$cur]['items'][$k] = $m[0]; }
            }
            $name = 'lddash_tabs_off[' . esc_attr($rk) . ']';
            ?>
            <div class="lddash-rp<?php echo $first ? ' is-on' : ''; ?>" data-role="<?php echo esc_attr($rk); ?>">
                <input type="hidden" name="<?php echo $name; ?>[_marker]" value="0">
                <p class="lddash-tact">
                    <button type="button" class="button button-small" data-lddash-all="1"><?php echo esc_html__( 'Enable all', 'ld-pro-dashboard' ); ?></button>
                    <button type="button" class="button button-small" data-lddash-all="0"><?php echo esc_html__( 'Disable all', 'ld-pro-dashboard' ); ?></button>
                </p>
                <?php if ($solo) : ?>
                    <div class="lddash-tg"><div class="lddash-tg-h"><?php echo esc_html__( 'Main tabs', 'ld-pro-dashboard' ); ?></div><div class="lddash-solo" style="padding:10px 12px">
                        <?php foreach ($solo as $k => $label) : ?>
                            <label><input type="checkbox" name="<?php echo $name; ?>[<?php echo esc_attr($k); ?>]" value="1" <?php checked(!in_array((string) $k, $off, true)); ?>> <?php echo esc_html($label); ?></label>
                        <?php endforeach; ?>
                    </div></div>
                <?php endif; ?>
                <?php foreach ($groups as $gk => $g) :
                    $g_on = !in_array((string) $gk, $off, true); ?>
                    <div class="lddash-tg<?php echo $g_on ? '' : ' is-off'; ?>">
                        <div class="lddash-tg-h"><label><input type="checkbox" class="lddash-parent" name="<?php echo $name; ?>[<?php echo esc_attr($gk); ?>]" value="1" <?php checked($g_on); ?>> <?php echo esc_html($g['label']); ?> <span style="font-weight:400;color:#787c82"><?php echo esc_html__( '(parent)', 'ld-pro-dashboard' ); ?></span></label></div>
                        <div class="lddash-tg-c">
                            <?php foreach ($g['items'] as $k => $label) : ?>
                                <label><input type="checkbox" class="lddash-child" name="<?php echo $name; ?>[<?php echo esc_attr($k); ?>]" value="1" <?php checked(!in_array((string) $k, $off, true)); ?>> <?php echo esc_html($label); ?></label>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php $first = false; endforeach; ?>
        <p class="description"><?php echo wp_kses_post( sprintf( __( 'Group Leaders: the “Learning content” group only appears when %s above is enabled.', 'ld-pro-dashboard' ), '<em>' . esc_html__( 'Group Leader content access', 'ld-pro-dashboard' ) . '</em>' ) ); ?></p>
    </div>
    <script>
    (function(){
        var box = document.currentScript.previousElementSibling;
        box.querySelectorAll('.lddash-rt').forEach(function(b){
            b.addEventListener('click', function(){
                box.querySelectorAll('.lddash-rt').forEach(function(x){ x.classList.toggle('is-on', x === b); });
                box.querySelectorAll('.lddash-rp').forEach(function(p){ p.classList.toggle('is-on', p.dataset.role === b.dataset.role); });
            });
        });
        box.querySelectorAll('.lddash-parent').forEach(function(c){
            c.addEventListener('change', function(){ c.closest('.lddash-tg').classList.toggle('is-off', !c.checked); });
        });
        box.querySelectorAll('[data-lddash-all]').forEach(function(b){
            b.addEventListener('click', function(){
                var on = b.dataset.lddashAll === '1', p = b.closest('.lddash-rp');
                p.querySelectorAll('input[type=checkbox]').forEach(function(c){ c.checked = on; });
                p.querySelectorAll('.lddash-tg').forEach(function(g){ var pc = g.querySelector('.lddash-parent'); if (pc) g.classList.toggle('is-off', !pc.checked); });
            });
        });
    })();
    </script>
    <?php
}

/**
 * Renders the whole settings page in wp-admin (shortcode box, login page, logo, colors, texts).
 */
function lddash_settings_page() {
    $cfg    = lddash_cfg();
    $colors = $cfg['colors'];
    $texts  = $cfg['texts'];
    $logo   = $cfg['logo'];
    $el_on  = !empty($cfg['use_elementor_globals']);
    $lc_on  = !empty($cfg['leader_content']);
    $lb_on  = !empty($cfg['leaderboard']);
    ?>
    <div class="wrap">
        <h1><?php echo esc_html__( 'LearnDash PRO Dashboard Settings', 'ld-pro-dashboard' ); ?></h1>

        <!-- Shortcode box: paste this on any page to show the dashboard -->
        <h2 class="title"><?php echo esc_html__( 'Dashboard Shortcode', 'ld-pro-dashboard' ); ?></h2>
        <table class="form-table">
            <tr>
                <th><label for="lddash_sc"><?php echo esc_html__( 'Shortcode', 'ld-pro-dashboard' ); ?></label></th>
                <td>
                    <input type="text" id="lddash_sc" class="regular-text code" value="[ld_dashboard]" readonly onclick="this.select();">
                    <button type="button" class="button button-primary" data-lddash-copy="lddash_sc"><?php echo esc_html__( 'Copy', 'ld-pro-dashboard' ); ?></button>
                    <span class="lddash-copied" style="display:none;color:#16a34a;margin-left:8px;"><?php echo esc_html__( 'Copied!', 'ld-pro-dashboard' ); ?></span>
                    <p class="description"><?php echo esc_html__( 'Paste this shortcode on any page (Elementor Shortcode widget or the normal editor) to show the dashboard.', 'ld-pro-dashboard' ); ?></p>
                </td>
            </tr>
            <tr>
                <th><label for="lddash_sc2"><?php echo esc_html__( 'Inside theme layout', 'ld-pro-dashboard' ); ?></label></th>
                <td>
                    <input type="text" id="lddash_sc2" class="regular-text code" value='[ld_dashboard fullscreen="no"]' readonly onclick="this.select();">
                    <button type="button" class="button" data-lddash-copy="lddash_sc2"><?php echo esc_html__( 'Copy', 'ld-pro-dashboard' ); ?></button>
                    <span class="lddash-copied" style="display:none;color:#16a34a;margin-left:8px;"><?php echo esc_html__( 'Copied!', 'ld-pro-dashboard' ); ?></span>
                    <p class="description"><?php echo esc_html__( 'Use this if you do not want the full-screen mode (dashboard stays inside your theme layout).', 'ld-pro-dashboard' ); ?></p>
                </td>
            </tr>
        </table>
        <script>
        /* Copy button: copies the shortcode text to the clipboard. */
        document.querySelectorAll('[data-lddash-copy]').forEach(function(btn){
            btn.addEventListener('click', function(){
                var input = document.getElementById(btn.dataset.lddashCopy);
                var note = btn.parentNode.querySelector('.lddash-copied');
                function ok(){ if(note){ note.style.display='inline'; setTimeout(function(){ note.style.display='none'; }, 1800); } }
                input.select();
                if (navigator.clipboard && window.isSecureContext) { navigator.clipboard.writeText(input.value).then(ok); }
                else { document.execCommand('copy'); ok(); }
            });
        });
        </script>

        <form method="post" action="options.php">
            <?php settings_fields('lddash_settings_group'); ?>

            <h2 class="title"><?php echo esc_html__( 'Global Settings', 'ld-pro-dashboard' ); ?></h2>
            <table class="form-table">
                <tr>
                    <th><label for="lddash_login_page"><?php echo esc_html__( 'Login Page', 'ld-pro-dashboard' ); ?></label></th>
                    <td>
                        <?php
                        // Page dropdown: the page chosen here is used for the "Login" link when a visitor is not logged in.
                        wp_dropdown_pages([
                            'name'              => 'lddash_login_page',
                            'id'                => 'lddash_login_page',
                            'selected'          => (int) $cfg['login_page'],
                            'show_option_none'  => __('— Default WordPress login —', 'ld-pro-dashboard'),
                            'option_none_value' => '0',
                        ]);
                        ?>
                        <p class="description"><?php echo wp_kses_post( sprintf( __( 'When a user is not logged in, the dashboard shows a Login link. Select your own login page here so users do not go to the default wp-login.php. After login they are sent back via %s (your login form must support it).', 'ld-pro-dashboard' ), '<code>?redirect_to=</code>' ) ); ?></p>
                    </td>
                </tr>
                <tr>
                    <th><label for="lddash_logo"><?php echo esc_html__( 'Logo URL', 'ld-pro-dashboard' ); ?></label></th>
                    <td><input type="text" name="lddash_logo" id="lddash_logo" value="<?php echo esc_attr($logo); ?>" class="regular-text" placeholder="https://example.com/logo.png"></td>
                </tr>
                <tr>
                    <th><label for="lddash_use_elementor_globals"><?php echo esc_html__( 'Elementor Global Colors', 'ld-pro-dashboard' ); ?></label></th>
                    <td>
                        <label>
                            <input type="checkbox" name="lddash_use_elementor_globals" id="lddash_use_elementor_globals" value="1" <?php checked($el_on); ?>>
                            <?php echo esc_html__( 'Inherit Primary, Accent, and Text colors from Elementor Global Styles (if active)', 'ld-pro-dashboard' ); ?>
                        </label>
                    </td>
                </tr>
                <tr>
                    <th><label for="lddash_leader_content"><?php echo esc_html__( 'Group Leader content access', 'ld-pro-dashboard' ); ?></label></th>
                    <td>
                        <label>
                            <input type="checkbox" name="lddash_leader_content" id="lddash_leader_content" value="1" <?php checked($lc_on); ?>>
                            <?php echo wp_kses_post( sprintf( __( 'Allow Group Leaders to create and edit their %s courses, lessons, topics and quizzes from the dashboard', 'ld-pro-dashboard' ), '<strong>' . esc_html__( 'own', 'ld-pro-dashboard' ) . '</strong>' ) ); ?>
                        </label>
                        <p class="description"><?php echo esc_html__( 'Leaders can never see or change content created by other people. Admins always have full access.', 'ld-pro-dashboard' ); ?></p>
                    </td>
                </tr>
                <tr>
                    <th><label for="lddash_leaderboard"><?php echo esc_html__( 'Achievements leaderboard', 'ld-pro-dashboard' ); ?></label></th>
                    <td>
                        <label>
                            <input type="checkbox" name="lddash_leaderboard" id="lddash_leaderboard" value="1" <?php checked($lb_on); ?>>
                            <?php echo esc_html__( 'Show the achievements leaderboard (other learners\' names, badges and points) to students and Group Leaders', 'ld-pro-dashboard' ); ?>
                        </label>
                        <p class="description"><?php echo esc_html__( 'Off: everyone sees only their own badges and points. Admins always see the leaderboard.', 'ld-pro-dashboard' ); ?></p>
                    </td>
                </tr>
                <tr>
                    <th><label for="lddash_seat_buy_url"><?php echo esc_html__( 'Buy more seats link', 'ld-pro-dashboard' ); ?></label></th>
                    <td>
                        <input type="url" class="regular-text" name="lddash_seat_buy_url" id="lddash_seat_buy_url" value="<?php echo esc_attr( (string) get_option( 'lddash_seat_buy_url', '' ) ); ?>" placeholder="https://">
                        <p class="description"><?php echo esc_html__( 'Where group leaders go to buy more seats when their group is full. Leave empty to use the product the company originally bought.', 'ld-pro-dashboard' ); ?></p>
                    </td>
                </tr>
            </table>

            <?php lddash_tabs_settings_ui(); ?>

            <h2 class="title"><?php echo esc_html__( 'Colors', 'ld-pro-dashboard' ); ?></h2>
            <table class="form-table">
                <?php
                $color_fields = [
                    'primary' => __('Primary Color', 'ld-pro-dashboard'), 'primary_dark' => __('Primary Dark', 'ld-pro-dashboard'), 'accent' => __('Accent Color', 'ld-pro-dashboard'),
                    'success' => __('Success', 'ld-pro-dashboard'), 'warning' => __('Warning', 'ld-pro-dashboard'), 'danger' => __('Danger', 'ld-pro-dashboard'),
                    'sidebar_bg' => __('Sidebar Background', 'ld-pro-dashboard'), 'sidebar_text' => __('Sidebar Text', 'ld-pro-dashboard'),
                    'bg' => __('Page Background', 'ld-pro-dashboard'), 'card' => __('Card Background', 'ld-pro-dashboard'),
                    'text' => __('Global Text', 'ld-pro-dashboard'), 'muted' => __('Muted Text', 'ld-pro-dashboard'), 'border' => __('Borders', 'ld-pro-dashboard'),
                ];
                foreach($color_fields as $key => $label) {
                    $val = $colors[$key] ?? '#ffffff';
                    echo '<tr><th><label for="color_'.$key.'">'.$label.'</label></th>';
                    echo '<td><input type="color" name="lddash_colors['.$key.']" id="color_'.$key.'" value="'.esc_attr($val).'"> <code>'.esc_html($val).'</code></td></tr>';
                }
                ?>
            </table>

            <h2 class="title"><?php echo esc_html__( 'Global Texts', 'ld-pro-dashboard' ); ?></h2>
            <table class="form-table">
                <?php
                $text_fields = [
                    'login_text'          => __('Login Message', 'ld-pro-dashboard'),
                    'welcome_text'        => __('Student Welcome Text', 'ld-pro-dashboard'),
                    'empty_courses'       => __('Empty Courses Message', 'ld-pro-dashboard'),
                    'no_quiz'             => __('No Quiz Attempts Message', 'ld-pro-dashboard'),
                    'course_btn_start'    => __('Start Course Button', 'ld-pro-dashboard'),
                    'course_btn_continue' => __('Continue Course Button', 'ld-pro-dashboard'),
                    'course_btn_review'   => __('Review Course Button', 'ld-pro-dashboard'),
                ];
                foreach($text_fields as $key => $label) {
                    $val = $texts[$key] ?? '';
                    echo '<tr><th><label for="text_'.$key.'">'.$label.'</label></th>';
                    echo '<td><input type="text" name="lddash_texts['.$key.']" id="text_'.$key.'" value="'.esc_attr($val).'" class="regular-text"></td></tr>';
                }
                ?>
            </table>
            <?php submit_button(); ?>
        </form>
    </div>
    <?php
}
