<?php
/**
 * Frontend - group seats: total bought, used and left (display only, nothing is blocked here).
 *
 * Where the seat total comes from, in this order:
 *   1. a company membership plan of this plugin (Membership page)  -> handled by membership.php, shown as before
 *   2. a number the administrator typed for the group               -> group meta _lddash_seats_total
 *   3. LearnDash Groups Plus: the seat total it stores for the organization / team (see lddash_gp_seats()).
 *   4. WooCommerce purchases: the quantity of every paid order (completed / processing, minus refunds) placed by one of
 *      the group's leaders for a product ticked "Sells LearnDash group seats" (organization product: quantity = seats)
 *      or for a product linked to the group (LearnDash WooCommerce integration "Related groups").
 *
 * "Used" = members of the group, group leaders not counted (same rule as company seats).
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit; // Exit if accessed directly.
}

/** Product IDs (and their variations' parents) linked to a LearnDash group by the WooCommerce integration. */
function lddash_seat_product_groups( $product_id ) {
    $ids = [];
    foreach ( [ (int) $product_id, (int) wp_get_post_parent_id( $product_id ) ] as $pid ) {
        if ( $pid < 1 ) { continue; }
        $g = get_post_meta( $pid, '_related_group', true );
        foreach ( (array) ( is_array( $g ) ? $g : ( $g !== '' ? explode( ',', (string) $g ) : [] ) ) as $x ) { if ( (int) $x > 0 ) { $ids[] = (int) $x; } }
    }
    return array_values( array_unique( $ids ) );
}

/** True when a product (or its parent) is ticked as "Sells LearnDash group seats" (quantity bought = seats). */
function lddash_seat_product_sells( $product_id ) {
    foreach ( [ (int) $product_id, (int) wp_get_post_parent_id( $product_id ) ] as $pid ) {
        if ( $pid > 0 && get_post_meta( $pid, '_lddash_sells_seats', true ) === 'yes' ) { return true; }
    }
    return false;
}

/** Creation time (GMT) of a group. */
function lddash_seat_group_time( $gid ) { $d = get_post_field( 'post_date_gmt', $gid ); $t = $d ? strtotime( $d . ' UTC' ) : 0; return $t ?: 0; }

/**
 * The group a seat order belongs to. Saved on the order the first time, so it never moves.
 * The buyer leads one group: that group. Several groups: the one created right after the purchase (the group made for
 * this order, within 2 days); otherwise (a later top-up) the newest group created before the purchase.
 */
function lddash_seat_order_group( $order, $buyer ) {
    $saved = (int) $order->get_meta( '_lddash_seat_group' );
    if ( $saved > 0 && get_post_type( $saved ) === 'groups' ) { return $saved; }
    $groups = array_map( 'intval', (array) learndash_get_administrators_group_ids( $buyer ) );
    if ( ! $groups ) { return 0; }
    $paid = $order->get_date_created(); $t = $paid ? (int) $paid->getTimestamp() : time();
    $pick = 0; $best = PHP_INT_MAX; $before = 0; $before_t = -1;
    foreach ( $groups as $g ) {
        $gt = lddash_seat_group_time( $g );
        if ( $gt >= $t - 300 && $gt - $t < $best && $gt - $t <= 2 * DAY_IN_SECONDS ) { $best = $gt - $t; $pick = $g; }
        if ( $gt < $t && $gt > $before_t ) { $before_t = $gt; $before = $g; }
    }
    $fresh = ! $pick && time() - $t < HOUR_IN_SECONDS;   // brand-new order: its own group may not be created yet
    if ( ! $pick ) { $pick = count( $groups ) === 1 ? $groups[0] : $before; }
    if ( $pick && ! $fresh ) { $order->update_meta_data( '_lddash_seat_group', $pick ); $order->save_meta_data(); }
    return $pick;
}

/**
 * Seats bought through WooCommerce for a group (0 if none / WooCommerce not active). Paid orders (completed / processing)
 * of the group's leaders, found by account or billing email, minus refunds. Counted products:
 *  - products ticked "Sells LearnDash group seats" (quantity = seats), each order going to one group of its buyer;
 *  - products whose LearnDash "Related groups" is this group.
 * Cached; the cache resets on any order or product change.
 */
function lddash_seats_from_orders( $gid ) {
    $gid = (int) $gid; if ( $gid < 1 || ! function_exists( 'wc_get_orders' ) ) { return 0; }
    $leaders = lddash_group_leader_ids( $gid ); if ( ! $leaders ) { return 0; }
    sort( $leaders );
    $key = 'lddash_seatw_' . $gid . '_' . md5( (string) get_option( 'lddash_seat_ver', '1' ) . '|' . implode( ',', $leaders ) );
    $hit = empty( $GLOBALS['lddash_seat_nocache'] ) ? get_transient( $key ) : false; if ( $hit !== false ) { return (int) $hit; }
    $n = 0; $seen = [];
    foreach ( $leaders as $lid ) {
        $u = get_userdata( $lid ); $orders = [];
        $base = [ 'status' => [ 'completed', 'processing' ], 'limit' => -1, 'type' => 'shop_order' ];
        foreach ( (array) wc_get_orders( $base + [ 'customer_id' => $lid ] ) as $o ) { $orders[] = $o; }
        if ( $u && $u->user_email ) { foreach ( (array) wc_get_orders( $base + [ 'billing_email' => $u->user_email ] ) as $o ) { $orders[] = $o; } }   // guest checkout
        foreach ( $orders as $o ) {
            if ( ! is_object( $o ) || ! method_exists( $o, 'get_items' ) ) { continue; }
            $oid = (int) $o->get_id(); if ( isset( $seen[ $oid ] ) ) { continue; } $seen[ $oid ] = 1;
            $target = null;   // group of this order, worked out only when needed
            foreach ( $o->get_items() as $item_id => $item ) {
                $pid = method_exists( $item, 'get_variation_id' ) && $item->get_variation_id() ? $item->get_variation_id() : ( method_exists( $item, 'get_product_id' ) ? $item->get_product_id() : 0 );
                if ( ! $pid ) { continue; }
                $linked = lddash_seat_product_groups( $pid );
                if ( $linked ) { $hit_g = in_array( $gid, $linked, true ); }
                elseif ( lddash_seat_product_sells( $pid ) ) { if ( $target === null ) { $target = lddash_seat_order_group( $o, $lid ); } $hit_g = ( $target === $gid ); }
                else { $hit_g = false; }
                if ( ! $hit_g ) { continue; }
                $qty = (int) $item->get_quantity() + ( method_exists( $o, 'get_qty_refunded_for_item' ) ? (int) $o->get_qty_refunded_for_item( $item_id ) : 0 );   // refunded qty is negative
                $n += max( 0, $qty );
            }
        }
    }
    set_transient( $key, $n, 12 * HOUR_IN_SECONDS );
    return $n;
}

/* =====================================================================
 * LearnDash Groups Plus: read the seats Groups Plus stores (same rules as its own get_licenses_info_user()).
 *   - Seat total: post meta "number_of_licenses" (written by every Groups Plus WooCommerce purchase and "add seats").
 *     On a team when its organization / team was created through WooCommerce, otherwise on the organization (parent
 *     group), whose teams then share one pool. With Uncanny Groups active and an upgraded organization: "_ulgm_total_seats".
 *   - Seats used: members of the team, or of all teams of the organization; group leaders are taken off as Groups Plus
 *     does ("Team leaders use seats" setting + "number of team leaders to exclude").
 * ===================================================================== */

/** True when LearnDash Groups Plus is active. */
function lddash_gp_active() { return function_exists( 'get_licenses_info_user' ) || class_exists( '\LearnDash\Groups_Plus\Module\Group' ); }

/** Members of a group (users with LearnDash's group-user meta), and how many of them are group leaders. */
function lddash_gp_count_members( $gid ) {
    $ids = lddash_group_users( $gid ); $leaders = 0;
    foreach ( $ids as $u ) { $ud = get_userdata( $u ); if ( $ud && in_array( 'group_leader', (array) $ud->roles, true ) ) { $leaders++; } }
    return [ count( $ids ), $leaders ];
}

/** Groups Plus seats of a group: ['total','used','left','over','source'=>'groupsplus','shared'=>org id or 0], or null. */
function lddash_gp_seats( $gid ) {
    $gid = (int) $gid; if ( $gid < 1 || ! lddash_gp_active() ) { return null; }
    $parent = (int) wp_get_post_parent_id( $gid );
    $org    = $parent > 0 ? $parent : $gid;   // an organization, or a team without organization, is its own top
    $team_total = (int) get_post_meta( $gid, 'number_of_licenses', true );
    if ( $team_total > 0 && get_post_meta( $org, 'has_group_created_thru_wc', true ) && ( $parent > 0 || get_post_meta( $gid, '_groups_plus_is_non_organization_team', true ) ) ) {
        $total = $team_total; $pool = [ $gid ]; $exclude = (int) get_post_meta( $gid, 'no_of_team_leaders_to_exclude', true ); $shared = 0;
    } else {
        $total = (int) get_post_meta( $org, 'number_of_licenses', true );
        if ( ! function_exists( 'is_plugin_active' ) && defined( 'ABSPATH' ) && file_exists( ABSPATH . 'wp-admin/includes/plugin.php' ) ) { include_once ABSPATH . 'wp-admin/includes/plugin.php'; }
        if ( function_exists( 'is_plugin_active' ) && is_plugin_active( 'uncanny-learndash-groups/uncanny-learndash-groups.php' ) && get_post_meta( $org, '_ulgm_is_upgraded', true ) === 'yes' && (int) get_post_meta( $org, '_ulgm_total_seats', true ) > 0 ) {
            $total = (int) get_post_meta( $org, '_ulgm_total_seats', true );
        }
        $pool = function_exists( 'learndash_get_group_children' ) ? (array) learndash_get_group_children( $org ) : [];
        if ( $pool && function_exists( 'learndash_validate_groups' ) ) { $pool = (array) learndash_validate_groups( $pool ); }
        $pool = array_map( 'intval', $pool ); if ( ! $pool ) { $pool = [ $org ]; }   // no teams yet: the group's own members
        $exclude = (int) get_post_meta( $org, 'no_of_team_leaders_to_exclude', true ); $shared = ( $org !== $gid || count( $pool ) > 1 ) ? $org : 0;
    }
    if ( $total < 1 ) { return null; }
    $used = 0; $lead = 0;
    foreach ( $pool as $g ) { list( $m, $l ) = lddash_gp_count_members( $g ); $used += $m; $lead += $l; }
    $lead = get_site_option( 'team_leader_use_seat' ) ? $lead : 0;
    $used -= ( $lead > $exclude ? $exclude : $lead );
    $used = max( 0, $used );
    return [ 'total' => $total, 'used' => $used, 'left' => max( 0, $total - $used ), 'over' => max( 0, $used - $total ), 'source' => 'groupsplus', 'shared' => $shared ];
}

/**
 * Seat summary of a group, or null when the group has no seat total.
 * Returns ['total'=>int, 'used'=>int, 'left'=>int, 'over'=>int, 'source'=>'membership'|'manual'|'groupsplus'|'woocommerce'].
 */
function lddash_group_seats( $gid ) {
    $gid = (int) $gid; $total = 0; $src = '';
    if ( function_exists( 'lddash_mem_for_group' ) && ( $m = lddash_mem_for_group( $gid ) ) && (int) $m->seats > 0 ) { $total = (int) $m->seats; $src = 'membership'; }
    elseif ( ( $man = (int) get_post_meta( $gid, '_lddash_seats_total', true ) ) > 0 ) { $total = $man; $src = 'manual'; }
    elseif ( $gp = lddash_gp_seats( $gid ) ) { return $gp; }   // LearnDash Groups Plus keeps its own seat total
    elseif ( ( $w = lddash_seats_from_orders( $gid ) ) > 0 ) { $total = $w; $src = 'woocommerce'; }
    if ( $total < 1 ) { return null; }
    $used = lddash_seat_used( $gid );
    return [ 'total' => $total, 'used' => $used, 'left' => max( 0, $total - $used ), 'over' => max( 0, $used - $total ), 'source' => $src ];
}

/** Adds up one field of several seat summaries; a pool shared by teams of one organization is counted once. */
function lddash_seat_sum( $list, $field ) {
    $n = 0; $done = [];
    foreach ( (array) $list as $s ) { $k = ! empty( $s['shared'] ) ? 'org' . (int) $s['shared'] : null; if ( $k && isset( $done[ $k ] ) ) { continue; } if ( $k ) { $done[ $k ] = 1; } $n += (int) $s[ $field ]; }
    return $n;
}

/** Short text such as "3 of 5 seats used". */
function lddash_seat_text( $s ) {
    return sprintf( _n( '%1$d of %2$d seat used', '%1$d of %2$d seats used', (int) $s['total'], 'ld-pro-dashboard' ), (int) $s['used'], (int) $s['total'] );
}

/** Coloured pill: seats left, or how many learners are over the limit. */
function lddash_seat_pill( $s ) {
    if ( $s['over'] > 0 ) { return '<span class="ld-pill bad">' . esc_html( sprintf( _n( '%d over the limit', '%d over the limit', (int) $s['over'], 'ld-pro-dashboard' ), (int) $s['over'] ) ) . '</span>'; }
    return '<span class="ld-pill ' . ( $s['left'] > 0 ? 'ok' : 'warn' ) . '">' . esc_html( sprintf( _n( '%d seat left', '%d seats left', (int) $s['left'], 'ld-pro-dashboard' ), (int) $s['left'] ) ) . '</span>';
}

/** Seat panel for the group popup (groups without a company membership plan; those keep their own panel). */
function lddash_seat_box( $gid ) {
    $admin = lddash_is_admin(); if ( $admin ) { $GLOBALS['lddash_seat_nocache'] = true; }   // admins always see a fresh count
    $s = lddash_group_seats( $gid ); $o = '';
    if ( ! $s ) {   // no seat total yet: show the panel anyway, with used seats and a dash for the rest
        $o .= '<div class="ld-panel"><h4>' . lddash_icon( 'key', 15 ) . ' ' . esc_html__( 'Group seats', 'ld-pro-dashboard' ) . '</h4>'
            . '<div class="ld-mini"><div><b>—</b><span>' . esc_html__( 'Total seats', 'ld-pro-dashboard' ) . '</span></div><div><b>' . (int) lddash_seat_used( $gid ) . '</b><span>' . esc_html__( 'Seats used', 'ld-pro-dashboard' ) . '</span></div><div><b>—</b><span>' . esc_html__( 'Seats left', 'ld-pro-dashboard' ) . '</span></div></div>'
            . '<small>' . esc_html__( 'No seats recorded for this group yet.', 'ld-pro-dashboard' ) . '</small>';
    } else {
        if ( $s['source'] === 'manual' ) { $note = __( 'Seat total set by the administrator.', 'ld-pro-dashboard' ); }
        elseif ( $s['source'] === 'groupsplus' ) { $note = ! empty( $s['shared'] ) ? sprintf( __( 'Seats from Groups Plus, shared by all teams of %s.', 'ld-pro-dashboard' ), get_the_title( $s['shared'] ) ) : __( 'Seats from Groups Plus.', 'ld-pro-dashboard' ); }
        else { $note = __( 'Seats bought through WooCommerce orders.', 'ld-pro-dashboard' ); }
        $pct  = min( 100, (int) round( $s['used'] / max( 1, $s['total'] ) * 100 ) );
        $o .= '<div class="ld-panel"><h4>' . lddash_icon( 'key', 15 ) . ' ' . esc_html__( 'Group seats', 'ld-pro-dashboard' ) . '</h4>'
            . '<div class="ld-mini"><div><b>' . (int) $s['total'] . '</b><span>' . esc_html__( 'Total seats', 'ld-pro-dashboard' ) . '</span></div><div><b>' . (int) $s['used'] . '</b><span>' . esc_html__( 'Seats used', 'ld-pro-dashboard' ) . '</span></div><div><b>' . (int) $s['left'] . '</b><span>' . esc_html__( 'Seats left', 'ld-pro-dashboard' ) . '</span></div></div>'
            . lddash_bar( $pct ) . '<div class="ld-row" style="margin-top:8px">' . lddash_seat_pill( $s ) . '</div>'
            . '<small>' . esc_html( $s['source'] === 'groupsplus' ? $note : $note . ' ' . __( 'Group leaders do not use a seat.', 'ld-pro-dashboard' ) ) . '</small>';
    }
    if ( $admin ) {
        $man = (int) get_post_meta( $gid, '_lddash_seats_total', true );
        $o .= '<div class="ld-inline" style="margin-top:10px"><label class="ld-f"><span>' . esc_html__( 'Total seats (set by admin)', 'ld-pro-dashboard' ) . '</span><input type="number" min="0" step="1" name="seats" value="' . ( $man > 0 ? $man : '' ) . '"></label>'
            . '<small>' . esc_html__( 'Leave empty to count WooCommerce purchases automatically (products linked to this group).', 'ld-pro-dashboard' ) . '</small>'
            . '<div class="ld-row">' . lddash_btn( __( 'Save seats', 'ld-pro-dashboard' ), 'data-do="group_seats" data-group="' . (int) $gid . '"', 'sm' ) . '</div></div>';
    }
    return $o . ( $admin ? lddash_seat_check( $gid ) : '' ) . '</div>';
}

/**
 * Product a group leader can buy to get more seats: the "Buy more seats link" setting, otherwise the product the company
 * bought (Groups Plus organization / seats product, or a product linked to the group or ticked "Sells seats").
 */
function lddash_seat_buy_url( $gid ) {
    $set = trim( (string) get_option( 'lddash_seat_buy_url', '' ) );
    if ( $set !== '' ) { return $set; }
    $gid = (int) $gid; if ( $gid < 1 || ! function_exists( 'wc_get_orders' ) ) { return ''; }
    $key = 'lddash_seatbuy_' . $gid; $hit = get_transient( $key ); if ( $hit !== false ) { return (string) $hit; }
    $url = ''; $org = (int) wp_get_post_parent_id( $gid ); $mine = array_filter( [ $gid, $org ] );
    foreach ( lddash_group_leader_ids( $gid ) as $lid ) {
        foreach ( (array) wc_get_orders( [ 'customer_id' => $lid, 'status' => [ 'completed', 'processing' ], 'limit' => 20, 'orderby' => 'date', 'order' => 'DESC', 'type' => 'shop_order' ] ) as $o ) {
            if ( ! is_object( $o ) || ! method_exists( $o, 'get_items' ) ) { continue; }
            foreach ( $o->get_items() as $item ) {
                $pid = method_exists( $item, 'get_product_id' ) ? (int) $item->get_product_id() : 0; if ( ! $pid ) { continue; }
                $prod = function_exists( 'wc_get_product' ) ? wc_get_product( $pid ) : null;
                $type = $prod && method_exists( $prod, 'get_type' ) ? $prod->get_type() : '';
                $hit_g = in_array( $type, [ 'groups_plus_organizations', 'groups_plus_organizations_groups', 'groups_plus_seats' ], true )
                    || array_intersect( $mine, lddash_seat_product_groups( $pid ) ) || lddash_seat_product_sells( $pid );
                if ( $hit_g && get_post_status( $pid ) === 'publish' ) { $url = (string) get_permalink( $pid ); break 3; }
            }
        }
    }
    set_transient( $key, $url, 6 * HOUR_IN_SECONDS );
    return $url;
}

/** Red box shown to a group leader when the group has no seats left, with a "Buy more seats" button. '' when seats remain. */
function lddash_seat_full_html( $gid ) {
    if ( lddash_is_admin() || ! function_exists( 'lddash_seat_left' ) ) { return ''; }
    $left = lddash_seat_left( $gid ); if ( $left === null || $left > 0 ) { return ''; }
    $s = lddash_group_seats( $gid ); if ( ! $s ) { return ''; }
    if ( $s['source'] === 'membership' ) {   // dashboard membership plans keep their own seat requests
        return '<div class="ld-note bad" role="status"><div>' . esc_html__( 'Seat limit reached for this company. Request more seats in the Membership page.', 'ld-pro-dashboard' ) . '</div></div>';
    }
    $url = lddash_seat_buy_url( $gid );
    return '<div class="ld-note bad" role="status"><div><b>' . esc_html( sprintf( __( 'No seats left in this group: %1$d of %2$d seats used.', 'ld-pro-dashboard' ), (int) $s['used'], (int) $s['total'] ) ) . '</b> '
        . esc_html__( 'Buy more seats to add more learners.', 'ld-pro-dashboard' )
        . ( $url ? '<div class="ld-row" style="margin-top:8px"><a class="ld-btn sm" href="' . esc_url( $url ) . '">' . esc_html__( 'Buy more seats', 'ld-pro-dashboard' ) . '</a></div>' : '' )
        . '</div></div>';
}

/** Three small boxes for a group card: "Total seats", "Seats used" and "Seats left" (dash when no total is set yet). */
function lddash_seat_mini( $gid ) {
    $s = lddash_group_seats( $gid ); $used = $s ? (int) $s['used'] : (int) lddash_seat_used( $gid );
    return '<div class="ld-mini"><div><b>' . ( $s ? (int) $s['total'] : '—' ) . '</b><span>' . esc_html__( 'Total seats', 'ld-pro-dashboard' ) . '</span></div>'
        . '<div><b>' . $used . '</b><span>' . esc_html__( 'Seats used', 'ld-pro-dashboard' ) . '</span></div>'
        . '<div><b>' . ( $s ? (int) $s['left'] : '—' ) . '</b><span>' . esc_html__( 'Seats left', 'ld-pro-dashboard' ) . '</span></div></div>'
        . ( $s ? '<div class="ld-row" style="margin:0 0 10px">' . lddash_seat_pill( $s ) . '</div>' : '' );
}

/**
 * Admin-only "Seat check": shows what the seat counter finds for a group, so a missing total can be explained.
 * Lists the leaders' recent orders (any status) with each product, quantity, "Sells seats" tick, Related groups and the
 * group the order was saved to, plus seat / limit values other plugins may have stored on the group or its leaders.
 */
function lddash_seat_check( $gid ) {
    if ( ! lddash_is_admin() ) { return ''; }
    $gid = (int) $gid; $rows = ''; $leaders = lddash_group_leader_ids( $gid );
    $yes = esc_html__( 'Yes', 'ld-pro-dashboard' ); $no = esc_html__( 'No', 'ld-pro-dashboard' );
    if ( function_exists( 'wc_get_orders' ) ) {
        foreach ( $leaders as $lid ) {
            $u = get_userdata( $lid ); $orders = []; $seen = [];
            $base = [ 'limit' => 20, 'type' => 'shop_order', 'orderby' => 'date', 'order' => 'DESC', 'status' => 'any' ];
            foreach ( (array) wc_get_orders( $base + [ 'customer_id' => $lid ] ) as $o ) { $orders[] = $o; }
            if ( $u && $u->user_email ) { foreach ( (array) wc_get_orders( $base + [ 'billing_email' => $u->user_email ] ) as $o ) { $orders[] = $o; } }
            foreach ( $orders as $o ) {
                if ( ! is_object( $o ) || ! method_exists( $o, 'get_items' ) ) { continue; }
                $oid = (int) $o->get_id(); if ( isset( $seen[ $oid ] ) ) { continue; } $seen[ $oid ] = 1;
                $st = method_exists( $o, 'get_status' ) ? (string) $o->get_status() : ''; $paid = in_array( $st, [ 'completed', 'processing' ], true );
                $dt = $o->get_date_created(); $saved = (int) $o->get_meta( '_lddash_seat_group' );
                foreach ( $o->get_items() as $item ) {
                    $pid = method_exists( $item, 'get_variation_id' ) && $item->get_variation_id() ? $item->get_variation_id() : ( method_exists( $item, 'get_product_id' ) ? $item->get_product_id() : 0 );
                    $sells = $pid && lddash_seat_product_sells( $pid ); $rel = $pid ? lddash_seat_product_groups( $pid ) : [];
                    $rows .= '<tr><td>#' . $oid . '<small>' . esc_html( ( $u ? $u->display_name : '' ) . ( $dt ? ' · ' . wp_date( get_option( 'date_format' ), $dt->getTimestamp() ) : '' ) ) . '</small></td>'
                        . '<td><span class="ld-pill ' . ( $paid ? 'ok' : 'bad' ) . '">' . esc_html( $st ) . '</span></td>'
                        . '<td>' . esc_html( method_exists( $item, 'get_name' ) ? $item->get_name() : '#' . $pid ) . '<small>ID ' . (int) $pid . '</small></td>'
                        . '<td>' . (int) $item->get_quantity() . '</td>'
                        . '<td><span class="ld-pill ' . ( $sells ? 'ok' : 'mut' ) . '">' . ( $sells ? $yes : $no ) . '</span></td>'
                        . '<td>' . esc_html( $rel ? implode( ', ', array_map( 'get_the_title', $rel ) ) : '—' ) . '</td>'
                        . '<td>' . esc_html( $saved ? get_the_title( $saved ) : '—' ) . '</td></tr>';
                }
            }
        }
    }
    // Seat / limit values other plugins may keep (group meta, leaders' user meta).
    $found = ''; $parent = (int) wp_get_post_parent_id( $gid );
    foreach ( array_filter( [ $gid, $parent ] ) as $pg ) {   // the group, and its parent organization (Groups Plus teams)
        foreach ( (array) get_post_meta( $pg ) as $k => $v ) {
            if ( preg_match( '/seat|limit|quantity|qty|licen|capacity|users|member|team|organi|groups_?plus|ldgp|product|order/i', $k ) && strpos( $k, '_lddash_' ) !== 0 && ! preg_match( '/^_(edit_|wp_|elementor)/', $k ) ) {
                $found .= '<li>' . esc_html( get_the_title( $pg ) . ( $pg === $parent ? ' (' . __( 'parent', 'ld-pro-dashboard' ) . ')' : '' ) ) . ': <code>' . esc_html( $k ) . '</code> = ' . esc_html( mb_substr( is_array( $v ) ? implode( ', ', array_map( function ( $x ) { return is_scalar( $x ) ? (string) $x : wp_json_encode( $x ); }, $v ) ) : (string) $v, 0, 160 ) ) . '</li>';
            }
        }
    }
    foreach ( $leaders as $lid ) {
        foreach ( (array) get_user_meta( $lid ) as $k => $v ) {
            if ( preg_match( '/seat|limit|quantity|qty|licen|capacity|groups_?plus|ldgp|organi/i', $k ) || ( strpos( $k, (string) $gid ) !== false && ! preg_match( '/^learndash_group_(users|leaders)_/', $k ) ) ) { $found .= '<li>' . esc_html( lddash_uname( $lid ) ) . ': <code>' . esc_html( $k ) . '</code> = ' . esc_html( mb_substr( is_array( $v ) ? implode( ', ', array_map( 'strval', $v ) ) : (string) $v, 0, 120 ) ) . '</li>'; }
        }
    }
    $lead = $leaders ? implode( ', ', array_map( 'lddash_uname', $leaders ) ) : '—';
    return '<details class="ld-panel" style="margin-top:12px"><summary><strong>' . esc_html__( 'Seat check (admin only)', 'ld-pro-dashboard' ) . '</strong></summary>'
        . '<p><small>' . esc_html( sprintf( __( 'Group leaders: %s. Seats are counted from paid orders (completed / processing) of these leaders for products ticked "Sells LearnDash group seats".', 'ld-pro-dashboard' ), $lead ) ) . '</small></p>'
        . ( $rows ? '<div class="ld-tw flat"><table class="ld-t"><thead><tr><th>' . esc_html__( 'Order', 'ld-pro-dashboard' ) . '</th><th>' . esc_html__( 'Status', 'ld-pro-dashboard' ) . '</th><th>' . esc_html__( 'Product', 'ld-pro-dashboard' ) . '</th><th>' . esc_html__( 'Qty', 'ld-pro-dashboard' ) . '</th><th>' . esc_html__( 'Sells seats', 'ld-pro-dashboard' ) . '</th><th>' . esc_html__( 'Related groups', 'ld-pro-dashboard' ) . '</th><th>' . esc_html__( 'Counted for', 'ld-pro-dashboard' ) . '</th></tr></thead><tbody>' . $rows . '</tbody></table></div>'
            : lddash_empty( function_exists( 'wc_get_orders' ) ? __( 'No WooCommerce orders found for this group\'s leaders (by account or billing email).', 'ld-pro-dashboard' ) : __( 'WooCommerce is not active.', 'ld-pro-dashboard' ) ) )
        . ( $found ? '<p><small><strong>' . esc_html__( 'Seat, team and organization values stored by other plugins (for example Groups Plus):', 'ld-pro-dashboard' ) . '</strong></small></p><ul style="margin:0 0 0 18px;font-size:13px">' . $found . '</ul>' : '' )
        . '</details>';
}

/** Saves the administrator's seat total of a group (0 / empty = count WooCommerce purchases). */
function lddash_save_group_seats( $gid, $val ) {
    $n = absint( $val );
    if ( $n > 0 ) { update_post_meta( $gid, '_lddash_seats_total', $n ); } else { delete_post_meta( $gid, '_lddash_seats_total' ); }
}

/* ---------- AJAX: admin saves a group's seat total from the dashboard popup ---------- */
add_filter( 'lddash_ajax_actions', function ( $a ) {
    $a['group_seats'] = function ( $x ) {
        $gid = absint( $_POST['group'] ?? 0 );
        if ( ! lddash_is_admin() || ! $gid || get_post_type( $gid ) !== 'groups' ) { wp_send_json_error( __( 'Permission denied.', 'ld-pro-dashboard' ) ); }
        lddash_save_group_seats( $gid, $_POST['seats'] ?? '' );
        wp_send_json_success( [ 'msg' => __( 'Seats saved', 'ld-pro-dashboard' ) ] );
    };
    return $a;
} );

/* ---------- Seat totals from orders are cached: reset when an order changes ---------- */
$lddash_seat_reset = function () { update_option( 'lddash_seat_ver', (string) microtime( true ), false ); };
add_action( 'woocommerce_order_status_changed', $lddash_seat_reset );
add_action( 'woocommerce_order_refunded', $lddash_seat_reset );
add_action( 'woocommerce_delete_order', $lddash_seat_reset );
add_action( 'woocommerce_trash_order', $lddash_seat_reset );
add_action( 'save_post_groups', $lddash_seat_reset );            // a group was created / changed
add_action( 'ld_added_leader_group_access', $lddash_seat_reset ); // a group got a (new) leader

/* ---------- WooCommerce product: "Sells LearnDash group seats" tick box (General tab) ---------- */
add_action( 'woocommerce_product_options_general_product_data', function () {
    if ( ! function_exists( 'woocommerce_wp_checkbox' ) || lddash_gp_active() ) { return; }   // Groups Plus handles its own seat products
    woocommerce_wp_checkbox( [ 'id' => '_lddash_sells_seats', 'label' => __( 'Sells LearnDash group seats', 'ld-pro-dashboard' ), 'description' => __( 'Organization product: the quantity bought is added to the buyer\'s group as seats (shown on the dashboard).', 'ld-pro-dashboard' ) ] );
} );
add_action( 'woocommerce_process_product_meta', function ( $post_id ) {
    update_post_meta( $post_id, '_lddash_sells_seats', ! empty( $_POST['_lddash_sells_seats'] ) ? 'yes' : 'no' );
    update_option( 'lddash_seat_ver', (string) microtime( true ), false );
} );

/* ---------- wp-admin: "Dashboard seats" box on the LearnDash group edit screen ---------- */
add_action( 'add_meta_boxes_groups', function () {
    add_meta_box( 'lddash_seats', __( 'Dashboard seats', 'ld-pro-dashboard' ), function ( $post ) {
        wp_nonce_field( 'lddash_seats', 'lddash_seats_nonce' );
        $man = (int) get_post_meta( $post->ID, '_lddash_seats_total', true ); $s = lddash_group_seats( $post->ID );
        echo '<p><label for="lddash_seats_total"><strong>' . esc_html__( 'Total seats', 'ld-pro-dashboard' ) . '</strong></label><br><input type="number" min="0" step="1" id="lddash_seats_total" name="lddash_seats_total" value="' . ( $man > 0 ? (int) $man : '' ) . '" style="width:100%"></p>';
        echo '<p class="description">' . esc_html__( 'Leave empty to count WooCommerce purchases automatically (products linked to this group).', 'ld-pro-dashboard' ) . '</p>';
        if ( $s ) { echo '<p>' . esc_html( lddash_seat_text( $s ) ) . '</p>'; }
    }, 'groups', 'side' );
} );
add_action( 'save_post_groups', function ( $post_id ) {
    if ( ! isset( $_POST['lddash_seats_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['lddash_seats_nonce'] ) ), 'lddash_seats' ) ) { return; }
    if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || ! current_user_can( 'edit_post', $post_id ) ) { return; }
    lddash_save_group_seats( $post_id, $_POST['lddash_seats_total'] ?? '' );
} );
