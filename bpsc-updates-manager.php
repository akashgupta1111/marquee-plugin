<?php
/**
 * Plugin Name: BPSC Updates Manager
 * Description: Client-manageable "Important Updates" notification widget. Add updates like normal posts — design/code stays hidden. Use shortcode [bpsc_updates] to display.
 * Version: 1.0
 * Author: Ping Media
 */

if ( ! defined( 'ABSPATH' ) ) exit; // Security: no direct access

/* ==========================================================
   1. REGISTER CUSTOM POST TYPE: "Updates"
   ========================================================== */
function bpscw_register_cpt() {
    $labels = array(
        'name'               => 'Updates',
        'singular_name'      => 'Update',
        'menu_name'          => 'Updates',
        'add_new'            => 'Add New Update',
        'add_new_item'       => 'Add New Update',
        'edit_item'          => 'Edit Update',
        'new_item'           => 'New Update',
        'view_item'          => 'View Update',
        'all_items'          => 'All Updates',
        'search_items'       => 'Search Updates',
        'not_found'          => 'No updates found',
    );

    $args = array(
        'labels'             => $labels,
        'public'             => false,
        'show_ui'            => true,
        'show_in_menu'       => true,
        'menu_icon'          => 'dashicons-megaphone',
        'menu_position'      => 20,
        'supports'           => array( 'title' ),
        'capability_type'    => 'post',
        'hierarchical'       => false,
        'has_archive'        => false,
        'rewrite'            => false,
        'query_var'          => false,
    );

    register_post_type( 'bpsc_update', $args );
}
add_action( 'init', 'bpscw_register_cpt' );


/* ==========================================================
   2. META BOX: Link URL + Badge Type
   ========================================================== */
function bpscw_add_meta_box() {
    add_meta_box(
        'bpscw_details',
        'Update Details',
        'bpscw_meta_box_html',
        'bpsc_update',
        'normal',
        'high'
    );
}
add_action( 'add_meta_boxes', 'bpscw_add_meta_box' );

function bpscw_meta_box_html( $post ) {
    wp_nonce_field( 'bpscw_save_meta', 'bpscw_nonce' );

    $link       = get_post_meta( $post->ID, '_bpscw_link', true );
    $badge_type = get_post_meta( $post->ID, '_bpscw_badge_type', true );
    if ( ! $badge_type ) $badge_type = 'new';

    $badge_options = array(
        'new'      => 'New (Pink)',
        'hot'      => 'Hot (Amber)',
        'result'   => 'Result (Green)',
        'update'   => 'Update (Blue)',
        'urgent'   => 'Urgent (Pink)',
        'free'     => 'Free (Green)',
        'deadline' => 'Deadline (Amber)',
    );
    ?>
    <p>
        <label><strong>Link URL</strong> (jahan click karne par le jaana hai)</label><br>
        <input type="text" name="bpscw_link" value="<?php echo esc_attr( $link ); ?>" style="width:100%;" placeholder="https://example.com/page">
    </p>
    <p>
        <label><strong>Badge Type</strong> (color/label automatic set ho jayega)</label><br>
        <select name="bpscw_badge_type" style="width:100%;">
            <?php foreach ( $badge_options as $key => $label ) : ?>
                <option value="<?php echo esc_attr( $key ); ?>" <?php selected( $badge_type, $key ); ?>>
                    <?php echo esc_html( $label ); ?>
                </option>
            <?php endforeach; ?>
        </select>
    </p>
    <p style="color:#666;font-size:12px;">Note: "Date" apne aap post publish date se calculate hoga (Today / 2 days ago / 1 week ago).</p>
    <?php
}

function bpscw_save_meta( $post_id ) {
    if ( ! isset( $_POST['bpscw_nonce'] ) || ! wp_verify_nonce( $_POST['bpscw_nonce'], 'bpscw_save_meta' ) ) return;
    if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) return;
    if ( ! current_user_can( 'edit_post', $post_id ) ) return;

    if ( isset( $_POST['bpscw_link'] ) ) {
        update_post_meta( $post_id, '_bpscw_link', esc_url_raw( trim( $_POST['bpscw_link'] ) ) );
    }
    if ( isset( $_POST['bpscw_badge_type'] ) ) {
        update_post_meta( $post_id, '_bpscw_badge_type', sanitize_text_field( $_POST['bpscw_badge_type'] ) );
    }
}
add_action( 'save_post_bpsc_update', 'bpscw_save_meta' );


/* ==========================================================
   3. SHORTCODE: [bpsc_updates count="7"]
   ========================================================== */
function bpscw_shortcode( $atts ) {
    $atts = shortcode_atts( array( 'count' => 10 ), $atts );

    $query = new WP_Query( array(
        'post_type'      => 'bpsc_update',
        'posts_per_page' => intval( $atts['count'] ),
        'post_status'    => 'publish',
        'orderby'        => 'date',
        'order'          => 'DESC',
    ) );

    if ( ! $query->have_posts() ) {
        return '<!-- No updates added yet -->';
    }

    // Badge/dot config: type => [dot_class, badge_class, default_label]
    $config = array(
        'new'      => array( '',  '',      'New' ),
        'hot'      => array( 'a', 'amber', 'Hot' ),
        'result'   => array( 'g', 'green', 'Result' ),
        'update'   => array( 'b', 'blue',  'Update' ),
        'urgent'   => array( '',  '',      'Urgent' ),
        'free'     => array( 'g', 'green', 'Free' ),
        'deadline' => array( 'a', 'amber', 'Deadline' ),
    );

    $items_html = '';
    while ( $query->have_posts() ) {
        $query->the_post();
        $post_id    = get_the_ID();
        $link       = get_post_meta( $post_id, '_bpscw_link', true );
        if ( ! $link ) $link = '#';
        $badge_type = get_post_meta( $post_id, '_bpscw_badge_type', true );
        if ( ! isset( $config[ $badge_type ] ) ) $badge_type = 'new';

        list( $dot_class, $badge_class, $label ) = $config[ $badge_type ];

        $time_diff = human_time_diff( get_the_time( 'U', $post_id ), current_time( 'timestamp' ) );
        $date_label = ( ( current_time( 'timestamp' ) - get_the_time( 'U', $post_id ) ) < DAY_IN_SECONDS && date( 'j-n-Y' ) === get_the_date( 'j-n-Y' ) )
            ? 'Today'
            : $time_diff . ' ago';

        $items_html .= '<a class="bpscw-item" href="' . esc_url( $link ) . '" target="_blank">';
        $items_html .= '<div class="bpscw-dot ' . esc_attr( $dot_class ) . '"></div>';
        $items_html .= '<div class="bpscw-content">';
        $items_html .= '<div class="bpscw-title">' . esc_html( get_the_title() ) . '</div>';
        $items_html .= '<div class="bpscw-meta">' . esc_html( $date_label ) . '</div>';
        $items_html .= '</div>';
        $items_html .= '<span class="bpscw-badge ' . esc_attr( $badge_class ) . '">' . esc_html( $label ) . '</span>';
        $items_html .= '</a>';
    }
    wp_reset_postdata();

    // Duplicate once for seamless scroll animation (same as original design)
    $full_html = $items_html . $items_html;

    ob_start();
    ?>
    <div class="bpscw-sec">
        <div class="bpscw-right">
            <div class="bpscw-right-header">🔔 &nbsp;Important Updates</div>
            <div class="bpscw-scroll-area">
                <div class="bpscw-track">
                    <?php echo $full_html; ?>
                </div>
            </div>
        </div>
    </div>
    <?php
    return ob_get_clean();
}
add_shortcode( 'bpsc_updates', 'bpscw_shortcode' );


/* ==========================================================
   4. STYLES (same design as original — hidden from client)
   ========================================================== */
function bpscw_enqueue_styles() {
    $css = "
    .bpscw-sec { display:flex; min-height:420px; border-radius:0px 10px 10px 0px; overflow:hidden; font-family:'Montserrat', sans-serif; }
    .bpscw-right { width:100%; background:#fff; display:flex; flex-direction:column; }
    .bpscw-right-header { background:#00458f; color:#fff; font-size:13px; font-weight:800; text-transform:uppercase; letter-spacing:1px; padding:14px 20px; display:flex; align-items:center; gap:8px; flex-shrink:0; }
    .bpscw-scroll-area { flex:1; overflow:hidden; position:relative; min-height:340px; }
    .bpscw-track { position:absolute; top:0; left:0; right:0; display:flex; flex-direction:column; animation: bpscwUp 18s linear infinite; }
    .bpscw-track:hover { animation-play-state: paused; }
    @keyframes bpscwUp { 0% { transform: translateY(0); } 100% { transform: translateY(-50%); } }
    .bpscw-item { display:flex; align-items:flex-start; gap:12px; padding:14px 18px; border-bottom:1px solid #f0f0f0; text-decoration:none; transition:background 0.2s; }
    .bpscw-item:hover { background:#fff5fb; }
    .bpscw-dot { width:8px; height:8px; border-radius:50%; background:#dd127b; flex-shrink:0; margin-top:5px; animation: bpscwBlink 1.4s infinite; }
    .bpscw-dot.g { background:#27ae60; }
    .bpscw-dot.a { background:#e67e22; }
    .bpscw-dot.b { background:#00458f; }
    @keyframes bpscwBlink { 0%, 100% { opacity:1; } 50% { opacity:0.15; } }
    .bpscw-content { flex:1; min-width:0; }
    .bpscw-title { font-size:12.5px; font-weight:600; color:#222; line-height:1.45; margin-bottom:3px; word-break:break-word; }
    .bpscw-item:hover .bpscw-title { color:#dd127b; }
    .bpscw-meta { font-size:11px; color:#aaa; }
    .bpscw-badge { background:#fff0f7; color:#dd127b; font-size:10px; font-weight:700; padding:2px 8px; border-radius:10px; flex-shrink:0; border:1px solid #f5c6d8; margin-top:2px; white-space:nowrap; }
    .bpscw-badge.green { background:#f0fff4; color:#27ae60; border-color:#b2dfdb; }
    .bpscw-badge.amber { background:#fffbf0; color:#e67e22; border-color:#fde8b0; }
    .bpscw-badge.blue { background:#e8f0fe; color:#00458f; border-color:#b3cde8; }
    @media (max-width:1000px){ .bpscw-sec { border-radius:10px; } }
    @media (max-width:768px) {
        .bpscw-sec { flex-direction:column; min-height:unset; border-radius:10px; }
        .bpscw-right { width:100%; border-left:none; border-top:3px solid #dd127b; box-sizing:border-box; }
        .bpscw-scroll-area { min-height:280px; }
        .bpscw-title { font-size:12px; }
    }
    ";
    wp_register_style( 'bpscw-style', false );
    wp_enqueue_style( 'bpscw-style' );
    wp_add_inline_style( 'bpscw-style', $css );
}
add_action( 'wp_enqueue_scripts', 'bpscw_enqueue_styles' );
