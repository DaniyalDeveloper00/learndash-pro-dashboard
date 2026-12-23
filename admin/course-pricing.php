<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/** Course-specific one-time pricing. This does not alter LearnDash enrollment by itself. */
function lddash_add_course_pricing_box() {
    add_meta_box( 'lddash_course_pricing', __('Course Purchase Pricing', 'ld-pro-dashboard'), 'lddash_render_course_pricing_box', 'sfwd-courses', 'side', 'default' );
}
add_action( 'add_meta_boxes_sfwd-courses', 'lddash_add_course_pricing_box' );

function lddash_render_course_pricing_box( $post ) {
    wp_nonce_field( 'lddash_save_course_pricing', 'lddash_course_pricing_nonce' );
    $price = get_post_meta( $post->ID, '_lddash_course_price', true );
    $currency = get_post_meta( $post->ID, '_lddash_course_currency', true );
    if ( ! $currency ) { $currency = get_option( 'woocommerce_currency', 'USD' ); }
    ?>
    <p><label for="lddash_course_price"><strong><?php esc_html_e( __('One-time course price', 'ld-pro-dashboard'), 'ld-pro-dashboard' ); ?></strong></label>
    <input type="number" min="0" step="0.01" class="widefat" id="lddash_course_price" name="lddash_course_price" value="<?php echo esc_attr( $price ); ?>" placeholder="e.g. 49.00"></p>
    <p><label for="lddash_course_currency"><strong><?php esc_html_e( __('Currency code', 'ld-pro-dashboard'), 'ld-pro-dashboard' ); ?></strong></label>
    <input type="text" maxlength="3" class="widefat" id="lddash_course_currency" name="lddash_course_currency" value="<?php echo esc_attr( $currency ); ?>" placeholder="USD"></p>
    <p class="description"><?php echo esc_html__( 'Set the individual one-time price for this course. Leave empty to disable its individual purchase price. Checkout and enrollment automation will be connected in the next phase.', 'ld-pro-dashboard' ); ?></p>
    <?php
}

function lddash_save_course_pricing( $post_id ) {
    if ( ! isset( $_POST['lddash_course_pricing_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['lddash_course_pricing_nonce'] ) ), 'lddash_save_course_pricing' ) ) { return; }
    if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || ! current_user_can( 'edit_post', $post_id ) ) { return; }
    $price = isset( $_POST['lddash_course_price'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['lddash_course_price'] ) ) ) : '';
    if ( '' === $price ) { delete_post_meta( $post_id, '_lddash_course_price' ); }
    elseif ( is_numeric( $price ) && (float) $price >= 0 ) { update_post_meta( $post_id, '_lddash_course_price', number_format( (float) $price, 2, '.', '' ) ); }
    $currency = isset( $_POST['lddash_course_currency'] ) ? strtoupper( preg_replace( '/[^A-Z]/', '', sanitize_text_field( wp_unslash( $_POST['lddash_course_currency'] ) ) ) ) : '';
    if ( $currency ) { update_post_meta( $post_id, '_lddash_course_currency', substr( $currency, 0, 3 ) ); }
}
add_action( 'save_post_sfwd-courses', 'lddash_save_course_pricing' );
