<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/** Register the plan post type and its category taxonomy. */
function lddash_register_membership_plan_content() {
    register_post_type( 'ld_membership_plan', [
        'labels' => [ 'name'=>__('Membership Plans', 'ld-pro-dashboard'), 'singular_name'=>__('Membership Plan', 'ld-pro-dashboard'), 'menu_name'=>__('Membership Plans', 'ld-pro-dashboard'), 'add_new'=>__('Add New Plan', 'ld-pro-dashboard'), 'add_new_item'=>__('Add New Membership Plan', 'ld-pro-dashboard'), 'edit_item'=>__('Edit Membership Plan', 'ld-pro-dashboard'), 'all_items'=>__('All Plans', 'ld-pro-dashboard'), 'search_items'=>__('Search Plans', 'ld-pro-dashboard'), 'not_found'=>__('No plans found', 'ld-pro-dashboard') ],
        'public'=>true, 'show_ui'=>true, 'show_in_menu'=>true, 'show_in_rest'=>true, 'has_archive'=>false,
        'rewrite'=>[ 'slug'=>'membership-plan', 'with_front'=>false ], 'menu_icon'=>'dashicons-awards', 'menu_position'=>57,
        'supports'=>[ 'title','editor','excerpt','thumbnail','page-attributes' ], 'publicly_queryable'=>true,
    ] );
    register_taxonomy( 'ld_plan_type', [ 'ld_membership_plan' ], [
        'labels'=>[ 'name'=>__('Plan Categories', 'ld-pro-dashboard'),'singular_name'=>__('Plan Category', 'ld-pro-dashboard'),'menu_name'=>__('Plan Categories', 'ld-pro-dashboard'),'add_new_item'=>__('Add New Plan Category', 'ld-pro-dashboard') ],
        'public'=>true,'hierarchical'=>true,'show_ui'=>true,'show_admin_column'=>true,'show_in_rest'=>true,
        'rewrite'=>[ 'slug'=>'plan-category' ],
    ] );
}
add_action( 'init', 'lddash_register_membership_plan_content' );

/** Create the three standard plan categories once. */
function lddash_seed_plan_types() {
    foreach ( [ 'single-course'=>__('Single Course', 'ld-pro-dashboard'), 'individual-access'=>__('Individual All Access', 'ld-pro-dashboard'), 'company-access'=>__('Company All Access', 'ld-pro-dashboard') ] as $slug=>$name ) {
        if ( ! term_exists( $slug, 'ld_plan_type' ) ) { wp_insert_term( $name, 'ld_plan_type', [ 'slug'=>$slug ] ); }
    }
}
add_action( 'init', 'lddash_seed_plan_types', 20 );

function lddash_add_plan_meta_box() {
    add_meta_box( 'lddash_plan_configuration', __('Membership Plan Configuration', 'ld-pro-dashboard'), 'lddash_render_plan_meta_box', 'ld_membership_plan', 'normal', 'high' );
}
add_action( 'add_meta_boxes_ld_membership_plan', 'lddash_add_plan_meta_box' );

function lddash_render_plan_meta_box( $post ) {
    wp_nonce_field( 'lddash_save_plan_meta', 'lddash_plan_nonce' );
    $m=get_post_meta($post->ID); $v=function($key,$default='') use($m){ return isset($m[$key][0]) ? maybe_unserialize($m[$key][0]) : $default; };
    $billing=$v('_lddash_billing_type','recurring'); $access=$v('_lddash_course_access','all');
    $selected=(array)$v('_lddash_course_ids',[]); $courses=get_posts(['post_type'=>'sfwd-courses','post_status'=>'publish','numberposts'=>-1,'orderby'=>'title','order'=>'ASC']);
    ?>
    <style>.lddash-plan-fields{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:14px;max-width:1000px}.lddash-plan-field{background:#f8fafc;border:1px solid #e2e8f0;border-radius:9px;padding:13px;min-width:0}.lddash-plan-field label{display:block;font-weight:600;margin-bottom:7px}.lddash-plan-field input,.lddash-plan-field select{max-width:100%;width:100%}.lddash-plan-field small{display:block;color:#64748b;margin-top:6px}.lddash-plan-full{grid-column:1/-1}@media(max-width:782px){.lddash-plan-fields{grid-template-columns:1fr}}</style>
    <p><?php echo esc_html__( 'Select a category in the Plan Categories panel. Only relevant settings will be shown for that plan type. Checkout and recurring payments will be connected in a later phase.', 'ld-pro-dashboard' ); ?></p>
    <?php $plan_terms = get_terms( [ 'taxonomy' => 'ld_plan_type', 'hide_empty' => false ] ); $term_map = []; if ( ! is_wp_error( $plan_terms ) ) { foreach ( $plan_terms as $plan_term ) { $term_map[(string) $plan_term->term_id] = $plan_term->slug; } } ?>
    <script>document.addEventListener('DOMContentLoaded',function(){var box=document.getElementById('lddash_plan_configuration');if(!box)return;var billing=box.querySelector('[name="lddash_plan[billing_type]"]');var category=document.querySelectorAll('#ld_plan_typechecklist input[type=checkbox],#ld_plan_typediv input[type=checkbox]');var termMap=<?php echo wp_json_encode( $term_map ); ?>;function selected(){var v='';category.forEach(function(c){if(c.checked)v=termMap[c.value]||'';});return v;}function sync(){var cat=selected();var one=cat==='single-course';var company=cat==='company-access';var recurring=box.querySelectorAll('.lddash-recurring');var once=box.querySelectorAll('.lddash-one-time');var companyFields=box.querySelectorAll('.lddash-company');var courseFields=box.querySelectorAll('.lddash-course-access');if(billing){billing.value=one?'one_time':'recurring';billing.closest('.lddash-plan-field').style.display='none';}recurring.forEach(function(e){e.style.display=one?'none':'';});once.forEach(function(e){e.style.display=one?'':'none';});companyFields.forEach(function(e){e.style.display=company?'':'none';});courseFields.forEach(function(e){e.style.display=(one||cat==='individual-access'||company)?'':'none';});}category.forEach(function(c){c.addEventListener('change',sync);});sync();});</script>
    <div class="lddash-plan-fields">
      <div class="lddash-plan-field"><label><?php echo esc_html__( 'Billing Model', 'ld-pro-dashboard' ); ?></label><select name="lddash_plan[billing_type]"><option value="recurring" <?php selected($billing,'recurring'); ?>><?php echo esc_html__( 'Monthly / Yearly subscription', 'ld-pro-dashboard' ); ?></option><option value="one_time" <?php selected($billing,'one_time'); ?>><?php echo esc_html__( 'One-time payment', 'ld-pro-dashboard' ); ?></option></select></div>
      <div class="lddash-plan-field"><label><?php echo esc_html__( 'Currency Code', 'ld-pro-dashboard' ); ?></label><input name="lddash_plan[currency]" maxlength="3" value="<?php echo esc_attr($v('_lddash_currency','USD')); ?>"><small><?php echo esc_html__( 'Example: USD, GBP, PKR. Display only at this stage.', 'ld-pro-dashboard' ); ?></small></div>
      <div class="lddash-plan-field lddash-recurring"><label><?php echo esc_html__( 'Monthly Price (optional)', 'ld-pro-dashboard' ); ?></label><input type="number" min="0" step="0.01" name="lddash_plan[monthly_price]" value="<?php echo esc_attr($v('_lddash_monthly_price')); ?>"></div>
      <div class="lddash-plan-field lddash-recurring"><label><?php echo esc_html__( 'Yearly Price (optional)', 'ld-pro-dashboard' ); ?></label><input type="number" min="0" step="0.01" name="lddash_plan[yearly_price]" value="<?php echo esc_attr($v('_lddash_yearly_price')); ?>"></div>
      <div class="lddash-plan-field lddash-one-time"><label><?php echo esc_html__( 'One-time Price', 'ld-pro-dashboard' ); ?></label><input type="number" min="0" step="0.01" name="lddash_plan[one_time_price]" value="<?php echo esc_attr($v('_lddash_one_time_price')); ?>"></div>
      <div class="lddash-plan-field lddash-course-access"><label><?php echo esc_html__( 'Course Access', 'ld-pro-dashboard' ); ?></label><select name="lddash_plan[course_access]"><option value="all" <?php selected($access,'all'); ?>><?php echo esc_html__( 'All published courses (future courses included)', 'ld-pro-dashboard' ); ?></option><option value="selected" <?php selected($access,'selected'); ?>><?php echo esc_html__( 'Selected courses only', 'ld-pro-dashboard' ); ?></option></select></div>
      <div class="lddash-plan-field lddash-plan-full lddash-course-access"><label><?php echo esc_html__( 'Select Courses', 'ld-pro-dashboard' ); ?></label><select name="lddash_plan[course_ids][]" multiple size="6"><?php foreach($courses as $course): ?><option value="<?php echo esc_attr($course->ID); ?>" <?php selected(in_array((int)$course->ID,array_map('intval',$selected),true)); ?>><?php echo esc_html($course->post_title); ?></option><?php endforeach; ?></select><small><?php echo esc_html__( 'Applies when Course Access is set to Selected courses only. Use Ctrl/Command to select multiple courses.', 'ld-pro-dashboard' ); ?></small></div>
      <div class="lddash-plan-field lddash-company"><label><?php echo esc_html__( 'Included Employee Seats', 'ld-pro-dashboard' ); ?></label><input type="number" min="0" step="1" name="lddash_plan[included_seats]" value="<?php echo esc_attr($v('_lddash_included_seats','10')); ?>"><small><?php echo esc_html__( 'Company plans. Group Leader is excluded from employee seat count.', 'ld-pro-dashboard' ); ?></small></div>
      <div class="lddash-plan-field lddash-company"><label><?php echo esc_html__( 'Additional Seat Price', 'ld-pro-dashboard' ); ?></label><input type="number" min="0" step="0.01" name="lddash_plan[additional_seat_price]" value="<?php echo esc_attr($v('_lddash_additional_seat_price')); ?>"><small><?php echo esc_html__( 'Per extra employee seat; billing will be implemented later.', 'ld-pro-dashboard' ); ?></small></div>
      <div class="lddash-plan-field"><label><?php echo esc_html__( 'Access Duration (Days)', 'ld-pro-dashboard' ); ?></label><input type="number" min="0" step="1" name="lddash_plan[access_days]" value="<?php echo esc_attr($v('_lddash_access_days','0')); ?>"><small><?php echo esc_html__( '0 = controlled by the subscription/license in a later phase.', 'ld-pro-dashboard' ); ?></small></div>
      <div class="lddash-plan-field"><label><?php echo esc_html__( 'Frontend Button Label', 'ld-pro-dashboard' ); ?></label><input name="lddash_plan[button_label]" value="<?php echo esc_attr($v('_lddash_button_label',__('Choose Plan', 'ld-pro-dashboard'))); ?>"></div>
      <div class="lddash-plan-field lddash-plan-full"><label><?php echo esc_html__( 'Plan Button URL (optional)', 'ld-pro-dashboard' ); ?></label><input type="url" name="lddash_plan[cta_url]" value="<?php echo esc_url($v('_lddash_cta_url')); ?>" placeholder="https://example.com/contact/"><small><?php echo esc_html__( 'Until checkout is connected, link this to your enquiry/contact page. If empty, frontend shows Purchase setup pending.', 'ld-pro-dashboard' ); ?></small></div>
    </div>
    <?php
}

function lddash_save_plan_meta( $post_id ) {
    if ( ! isset($_POST['lddash_plan_nonce']) || ! wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['lddash_plan_nonce'])),'lddash_save_plan_meta') ) { return; }
    if ( (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) || ! current_user_can('edit_post',$post_id) ) { return; }
    if ( empty($_POST['lddash_plan']) || ! is_array($_POST['lddash_plan']) ) { return; }
    $in=wp_unslash($_POST['lddash_plan']);
    foreach(['billing_type','course_access','currency','button_label'] as $key) {
        if (!isset($in[$key])) continue; $val=sanitize_text_field($in[$key]);
        if($key==='billing_type' && !in_array($val,['recurring','one_time'],true)) $val='recurring';
        if($key==='course_access' && !in_array($val,['all','selected'],true)) $val='all';
        if($key==='currency') $val=strtoupper(substr(preg_replace('/[^A-Za-z]/','',$val),0,3));
        update_post_meta($post_id,'_lddash_'.$key,$val);
    }
    foreach(['monthly_price','yearly_price','one_time_price','additional_seat_price'] as $key) { if(isset($in[$key]) && trim((string)$in[$key])!=='') update_post_meta($post_id,'_lddash_'.$key,(string)max(0,(float)$in[$key])); else delete_post_meta($post_id,'_lddash_'.$key); }
    foreach(['included_seats','access_days'] as $key) if(isset($in[$key])) update_post_meta($post_id,'_lddash_'.$key,absint($in[$key]));
    $ids=isset($in['course_ids']) && is_array($in['course_ids']) ? array_values(array_filter(array_map('absint',$in['course_ids']))) : [];
    update_post_meta($post_id,'_lddash_course_ids',$ids);
    if(isset($in['cta_url'])) update_post_meta($post_id,'_lddash_cta_url',esc_url_raw($in['cta_url']));
}
add_action('save_post_ld_membership_plan','lddash_save_plan_meta');
