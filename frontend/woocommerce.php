<?php
/**
 * Frontend - WooCommerce customer orders and WooCommerce Subscriptions.
 * Uses WooCommerce APIs and native account management URLs; no duplicate order data is stored.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

/** Format an order/subscription status for the dashboard. */
function lddash_wc_status( $status ) {
    $status = wc_get_order_status_name( $status );
    return '<span class="ld-pill mut">' . esc_html( $status ) . '</span>';
}

/** WooCommerce orders: administrators see all orders; other dashboard roles see only their own. */
function lddash_sec_woo_orders() {
    if ( ! function_exists( 'wc_get_orders' ) || ! function_exists( 'wc_get_order' ) ) {
        return lddash_phead( __('WooCommerce Orders', 'ld-pro-dashboard'), __('Your store orders.', 'ld-pro-dashboard')) . lddash_empty( __('WooCommerce is not active. Activate WooCommerce to use this tab.', 'ld-pro-dashboard') );
    }
    $args = [ 'limit' => 50, 'orderby' => 'date', 'order' => 'DESC', 'return' => 'objects' ];
    if ( ! lddash_is_admin() ) { $args['customer_id'] = get_current_user_id(); }
    $orders = wc_get_orders( $args );
    $rows = '';
    foreach ( $orders as $order ) {
        if ( ! $order instanceof WC_Order ) { continue; }
        $id = $order->get_id();
        $date = $order->get_date_created();
        $items = [];
        foreach ( $order->get_items() as $item ) { $items[] = $item->get_name() . ' × ' . $item->get_quantity(); }
        $customer = lddash_is_admin() ? '<td>' . esc_html( $order->get_formatted_billing_full_name() ?: $order->get_billing_email() ) . '</td>' : '';
        $rows .= '<tr><td>#' . esc_html( $order->get_order_number() ) . '</td>' . $customer
            . '<td>' . esc_html( $date ? wc_format_datetime( $date ) : '—' ) . '</td>'
            . '<td>' . lddash_wc_status( $order->get_status() ) . '</td>'
            . '<td>' . wp_kses_post( $order->get_formatted_order_total() ) . '</td>'
            . '<td>' . esc_html( $items ? implode( ', ', $items ) : '—' ) . '</td>'
            . '<td class="ld-act">' . lddash_wc_view_btn( 'order', $id ) . '</td></tr>';
    }
    $headers = '<th>' . esc_html__('Order', 'ld-pro-dashboard') . '</th>' . ( lddash_is_admin() ? ('<th>' . esc_html__('Customer', 'ld-pro-dashboard') . '</th>') : '' ) . '<th>' . esc_html__('Date', 'ld-pro-dashboard') . '</th><th>' . esc_html__('Status', 'ld-pro-dashboard') . '</th><th>' . esc_html__('Total', 'ld-pro-dashboard') . '</th><th>' . esc_html__('Items', 'ld-pro-dashboard') . '</th><th></th>';
    return lddash_phead( __('WooCommerce Orders', 'ld-pro-dashboard'), lddash_is_admin() ? __('Recent store orders (up to 50).', 'ld-pro-dashboard') : __('Your recent purchases and order status.', 'ld-pro-dashboard') )
        . '<div class="ld-card">' . ( $rows ? '<div class="ld-tw"><table class="ld-t"><thead><tr>' . $headers . '</tr></thead><tbody>' . $rows . '</tbody></table></div>' : lddash_empty( __('No WooCommerce orders found.', 'ld-pro-dashboard') ) ) . '</div>';
}

/** WooCommerce Subscriptions: use official WCS API and native subscription view/manage pages. */
function lddash_sec_woo_subscriptions() {
    if ( ! function_exists( 'wcs_get_users_subscriptions' ) || ! function_exists( 'wcs_get_subscriptions' ) ) {
        return lddash_phead( __('WooCommerce Subscriptions', 'ld-pro-dashboard'), __('Recurring purchases and subscription status.', 'ld-pro-dashboard') )
            . lddash_empty( __('WooCommerce Subscriptions is not active. Install and activate the official WooCommerce Subscriptions extension to display subscriptions.', 'ld-pro-dashboard') );
    }
    if ( lddash_is_admin() ) {
        $subscriptions = wcs_get_subscriptions( [ 'subscriptions_per_page' => 50, 'orderby' => 'date', 'order' => 'DESC' ] );
    } else {
        $subscriptions = wcs_get_users_subscriptions( get_current_user_id() );
        uasort( $subscriptions, function( $a, $b ) { $ad = $a->get_date_created(); $bd = $b->get_date_created(); return ( $bd ? $bd->getTimestamp() : 0 ) <=> ( $ad ? $ad->getTimestamp() : 0 ); } );
        $subscriptions = array_slice( $subscriptions, 0, 50, true );
    }
    $rows = '';
    foreach ( $subscriptions as $subscription ) {
        if ( ! $subscription instanceof WC_Order ) { continue; }
        $id = $subscription->get_id();
        // Recheck ownership for non-admin users; never trust a third-party query result alone.
        if ( ! lddash_is_admin() && (int) $subscription->get_user_id() !== get_current_user_id() ) { continue; }
        $date = $subscription->get_date_created();
        $next = $subscription->get_date( 'next_payment' );
        $end = $subscription->get_date( 'end' );
        $customer = lddash_is_admin() ? '<td>' . esc_html( $subscription->get_formatted_billing_full_name() ?: $subscription->get_billing_email() ) . '</td>' : '';
        $products = [];
        foreach ( $subscription->get_items() as $item ) { $products[] = $item->get_name(); }
        $rows .= '<tr><td>#' . esc_html( $subscription->get_order_number() ) . '</td>' . $customer
            . '<td>' . esc_html( $date ? wc_format_datetime( $date ) : '—' ) . '</td>'
            . '<td>' . lddash_wc_status( $subscription->get_status() ) . '</td>'
            . '<td>' . wp_kses_post( $subscription->get_formatted_order_total() ) . '</td>'
            . '<td>' . esc_html( $next ? wc_format_datetime( $next ) : '—' ) . '</td>'
            . '<td>' . esc_html( $end ? wc_format_datetime( $end ) : '—' ) . '</td>'
            . '<td>' . esc_html( $products ? implode( ', ', $products ) : '—' ) . '</td>'
            . '<td class="ld-act">' . lddash_wc_view_btn( 'subscription', $id ) . '</td></tr>';
    }
    $headers = '<th>' . esc_html__('Subscription', 'ld-pro-dashboard') . '</th>' . ( lddash_is_admin() ? ('<th>' . esc_html__('Customer', 'ld-pro-dashboard') . '</th>') : '' ) . '<th>' . esc_html__('Started', 'ld-pro-dashboard') . '</th><th>' . esc_html__('Status', 'ld-pro-dashboard') . '</th><th>' . esc_html__('Total', 'ld-pro-dashboard') . '</th><th>' . esc_html__('Next payment', 'ld-pro-dashboard') . '</th><th>' . esc_html__('End date', 'ld-pro-dashboard') . '</th><th>' . esc_html__('Items', 'ld-pro-dashboard') . '</th><th></th>';
    return lddash_phead( __('WooCommerce Subscriptions', 'ld-pro-dashboard'), lddash_is_admin() ? __('Recent customer subscriptions (up to 50).', 'ld-pro-dashboard') : __('Your recurring purchases, renewal dates and subscription management.', 'ld-pro-dashboard') )
        . '<div class="ld-card">' . ( $rows ? '<div class="ld-tw"><table class="ld-t"><thead><tr>' . $headers . '</tr></thead><tbody>' . $rows . '</tbody></table></div>' : lddash_empty( __('No WooCommerce subscriptions found for this account.', 'ld-pro-dashboard') ) ) . '</div>';
}

/* =====================================================================
 * Popup for the "View" button of the Orders / Subscriptions tabs (the user stays on the dashboard).
 * ===================================================================== */

/** "View" button of one order or subscription row. $kind = order | subscription. */
function lddash_wc_view_btn( $kind, $id ) {
    return '<button type="button" class="ld-btn sm ghost" data-do="woo_view" data-kind="' . esc_attr( $kind ) . '" data-id="' . (int) $id . '">' . lddash_icon( 'eye', 15 ) . esc_html__('View', 'ld-pro-dashboard') . '</button>';
}

/** Plain text of a price / HTML snippet (for stat boxes, which escape their value). */
function lddash_wc_plain( $html ) { return trim( html_entity_decode( wp_strip_all_tags( (string) $html ), ENT_QUOTES, 'UTF-8' ) ); }

/** Subscription date as text ('—' when not set). WooCommerce Subscriptions returns a GMT date string. */
function lddash_wc_sub_date( $sub, $type ) {
    $d = $sub->get_date( $type ); $t = $d ? strtotime( $d . ' UTC' ) : 0;
    return $t ? wp_date( get_option( 'date_format' ), $t ) : '—';
}

/** Items table + totals box shared by the order and subscription popups. */
function lddash_wc_lines_html( $o ) {
    $r = '';
    foreach ( $o->get_items() as $item ) { $r .= '<tr><td>' . esc_html( $item->get_name() ) . '</td><td>' . (int) $item->get_quantity() . '</td><td>' . wp_kses_post( $o->get_formatted_line_subtotal( $item ) ) . '</td></tr>'; }
    $h = '<h3 class="ld-h" style="margin-top:6px">' . esc_html__('Items', 'ld-pro-dashboard') . '</h3>' . ( $r ? ('<div class="ld-tw"><table class="ld-t"><thead><tr><th>' . esc_html__('Item', 'ld-pro-dashboard') . '</th><th>' . esc_html__('Qty', 'ld-pro-dashboard') . '</th><th>' . esc_html__('Total', 'ld-pro-dashboard') . '</th></tr></thead><tbody>') . $r . '</tbody></table></div>' : lddash_empty( __('No items.', 'ld-pro-dashboard') ) );
    $t = ''; foreach ( (array) $o->get_order_item_totals() as $row ) { if ( empty( $row['label'] ) ) { continue; } $t .= '<div class="ld-li"><div style="flex:1">' . esc_html( preg_replace( '/:\s*$/', '', $row['label'] ) ) . '</div><strong>' . wp_kses_post( $row['value'] ?? '' ) . '</strong></div>'; }
    return $h . ( $t ? '<div class="ld-panel" style="margin-top:14px">' . $t . '</div>' : '' );
}

/** Billing / shipping address boxes. */
function lddash_wc_address_html( $o ) {
    $b = trim( (string) $o->get_formatted_billing_address( '' ) ); $s = trim( (string) $o->get_formatted_shipping_address( '' ) );
    $contact = array_filter( [ $o->get_billing_email(), $o->get_billing_phone() ] );
    if ( $b === '' && $s === '' && ! $contact ) { return ''; }
    return '<div class="ld-grid2" style="margin-top:14px">'
        . ( $b !== '' || $contact ? ('<div class="ld-panel"><h4>' . esc_html__('Billing', 'ld-pro-dashboard') . '</h4>') . wp_kses_post( $b ) . ( $contact ? '<small>' . esc_html( implode( ' · ', $contact ) ) . '</small>' : '' ) . '</div>' : '' )
        . ( $s !== '' ? ('<div class="ld-panel"><h4>' . esc_html__('Shipping', 'ld-pro-dashboard') . '</h4>') . wp_kses_post( $s ) . '</div>' : '' ) . '</div>';
}

/**
 * Builds the popup of one order or subscription. Administrators may open any; everyone else only their own.
 * Returns ['title'=>..., 'html'=>...].
 */
function lddash_wc_view_modal( $kind, $id ) {
    if ( $kind !== 'order' && $kind !== 'subscription' ) { return lddash_modal_err( __('Unknown item.', 'ld-pro-dashboard') ); }
    $sub = ( $kind === 'subscription' );
    if ( ! function_exists( 'wc_get_order' ) || ( $sub && ! function_exists( 'wcs_get_subscription' ) ) ) { return lddash_modal_err( $sub ? __('WooCommerce Subscriptions is not active.', 'ld-pro-dashboard') : __('WooCommerce is not active.', 'ld-pro-dashboard') ); }
    $o = $sub ? wcs_get_subscription( $id ) : wc_get_order( $id );
    if ( ! $o instanceof WC_Order || $o->get_type() !== ( $sub ? 'shop_subscription' : 'shop_order' ) ) { return lddash_modal_err( __('Not found.', 'ld-pro-dashboard') ); }
    $admin = lddash_is_admin();
    if ( ! $admin && (int) $o->get_user_id() !== get_current_user_id() ) { return lddash_modal_err(); }   // never show someone else's order
    $date = $o->get_date_created(); $label = ( $sub ? __('Subscription #', 'ld-pro-dashboard') : __('Order #', 'ld-pro-dashboard') ) . $o->get_order_number();
    $meta = [];
    if ( $admin ) { $meta[] = '<span><b>' . esc_html__('Customer:', 'ld-pro-dashboard') . '</b> ' . esc_html( $o->get_formatted_billing_full_name() ?: $o->get_billing_email() ) . '</span>'; }
    if ( $o->get_payment_method_title() ) { $meta[] = '<span><b>' . esc_html__('Payment:', 'ld-pro-dashboard') . '</b> ' . esc_html( $o->get_payment_method_title() ) . '</span>'; }
    if ( $sub ) { $meta[] = '<span><b>' . esc_html__('Billing:', 'ld-pro-dashboard') . '</b> ' . esc_html( sprintf( __( 'every %s', 'ld-pro-dashboard' ), function_exists( 'wcs_get_subscription_period_strings' ) ? wcs_get_subscription_period_strings( (int) $o->get_billing_interval(), $o->get_billing_period() ) : ( (int) $o->get_billing_interval() > 1 ? (int) $o->get_billing_interval() . ' ' : '' ) . $o->get_billing_period() ) ) . '</span>'; }
    $h = '<div class="ld-qmeta">' . implode( '', $meta ) . '</div>';
    if ( $sub ) {
        $last = lddash_wc_sub_date( $o, 'last_order_date_paid' ); if ( $last === '—' ) { $last = lddash_wc_sub_date( $o, 'last_payment' ); }
        $h .= '<div class="ld-stats sm">' . lddash_stat( __('Status', 'ld-pro-dashboard'), wc_get_order_status_name( $o->get_status() ), 'check', 2 ) . lddash_stat( __('Recurring total', 'ld-pro-dashboard'), lddash_wc_plain( $o->get_formatted_order_total() ), 'card', 6 ) . lddash_stat( __('Next payment', 'ld-pro-dashboard'), lddash_wc_sub_date( $o, 'next_payment' ), 'clock', 3 )
            . lddash_stat( __('Started', 'ld-pro-dashboard'), $date ? wc_format_datetime( $date ) : '—', 'play', 1 ) . lddash_stat( __('Last payment', 'ld-pro-dashboard'), $last, 'activity', 5 ) . lddash_stat( __('End date', 'ld-pro-dashboard'), lddash_wc_sub_date( $o, 'end' ), 'alert', 4 ) . '</div>';
    } else {
        $h .= '<div class="ld-stats sm">' . lddash_stat( __('Status', 'ld-pro-dashboard'), wc_get_order_status_name( $o->get_status() ), 'check', 2 ) . lddash_stat( __('Date', 'ld-pro-dashboard'), $date ? wc_format_datetime( $date ) : '—', 'clock', 3 ) . lddash_stat( __('Total', 'ld-pro-dashboard'), lddash_wc_plain( $o->get_formatted_order_total() ), 'card', 6 ) . '</div>';
    }
    $h .= lddash_wc_lines_html( $o ) . lddash_wc_address_html( $o );
    if ( ! $sub && $o->get_customer_note() ) { $h .= '<div class="ld-panel" style="margin-top:14px"><h4>' . esc_html__('Customer note', 'ld-pro-dashboard') . '</h4>' . esc_html( $o->get_customer_note() ) . '</div>'; }
    if ( $sub && method_exists( $o, 'get_related_orders' ) ) {
        $rr = '';
        foreach ( array_slice( (array) $o->get_related_orders( 'ids' ), 0, 20 ) as $rid ) {
            $ro = wc_get_order( $rid ); if ( ! $ro instanceof WC_Order || ( ! $admin && (int) $ro->get_user_id() !== get_current_user_id() ) ) { continue; }
            $rd = $ro->get_date_created(); $rr .= '<tr><td>#' . esc_html( $ro->get_order_number() ) . '</td><td>' . esc_html( $rd ? wc_format_datetime( $rd ) : '—' ) . '</td><td>' . lddash_wc_status( $ro->get_status() ) . '</td><td>' . wp_kses_post( $ro->get_formatted_order_total() ) . '</td></tr>';
        }
        if ( $rr ) { $h .= '<h3 class="ld-h" style="margin-top:14px">' . esc_html__('Related orders', 'ld-pro-dashboard') . '</h3><div class="ld-tw"><table class="ld-t"><thead><tr><th>' . esc_html__('Order', 'ld-pro-dashboard') . '</th><th>' . esc_html__('Date', 'ld-pro-dashboard') . '</th><th>' . esc_html__('Status', 'ld-pro-dashboard') . '</th><th>' . esc_html__('Total', 'ld-pro-dashboard') . '</th></tr></thead><tbody>' . $rr . '</tbody></table></div>'; }
    }
    // Full WooCommerce page (opens in a new tab) for actions such as pay, cancel or edit.
    if ( $admin ) { $url = method_exists( $o, 'get_edit_order_url' ) ? $o->get_edit_order_url() : get_edit_post_link( $id, 'raw' ); $btn = __('Manage in WooCommerce', 'ld-pro-dashboard'); }
    elseif ( $sub ) { $url = function_exists( 'wcs_get_view_subscription_url' ) ? wcs_get_view_subscription_url( $id ) : wc_get_endpoint_url( 'view-subscription', $id, wc_get_page_permalink( 'myaccount' ) ); $btn = __('Manage subscription', 'ld-pro-dashboard'); }
    else { $url = function_exists( 'wc_get_endpoint_url' ) ? wc_get_endpoint_url( 'view-order', $id, wc_get_page_permalink( 'myaccount' ) ) : $o->get_view_order_url(); $btn = __('Open full order page', 'ld-pro-dashboard'); }
    if ( $url ) { $h .= '<div class="ld-row" style="margin-top:16px"><a class="ld-btn sm ghost" target="_blank" rel="noopener" href="' . esc_url( $url ) . '">' . lddash_icon( 'link', 15 ) . esc_html( $btn ) . '</a></div>'; }
    return [ 'title' => $label, 'html' => $h ];
}

add_filter( 'lddash_student_actions', function( $a ) { return array_merge( $a, [ 'woo_view' ] ); } );
add_filter( 'lddash_ajax_actions', function( $a ) {
    $a['woo_view'] = function( $x ) { wp_send_json_success( lddash_wc_view_modal( sanitize_key( $_POST['kind'] ?? '' ), absint( $_POST['id'] ?? 0 ) ) ); };
    return $a;
} );
