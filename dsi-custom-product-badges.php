<?php
/**
 * Plugin Name: Custom Product Badges
 * Description: Adds configurable badges to WooCommerce products with presets, custom text, colors, category/tag defaults, and position/case options.
 * Author: Michael Patrick
 * Version: 1.3.0
 * Text Domain: dsi-custom-product-badges
 * Requires Woocommerce
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class DSI_Custom_Product_Badges {

    const OPTION_PRESETS  = 'dsi_cpb_presets';
    const OPTION_SETTINGS = 'dsi_cpb_settings';

    public function __construct() {
        add_action( 'plugins_loaded', array( $this, 'check_woocommerce' ), 11 );
    }

    public function check_woocommerce() {
        if ( ! class_exists( 'WooCommerce' ) ) {
            add_action( 'admin_notices', array( $this, 'admin_notice_woocommerce_required' ) );
            return;
        }
        $this->init();
    }

    public function admin_notice_woocommerce_required() {
        if ( ! current_user_can( 'manage_woocommerce' ) ) {
            return;
        }
        echo '<div class="notice notice-error"><p><strong>DSI Custom Product Badges</strong> requires WooCommerce to be installed and active.</p></div>';
    }

    public function init() {
        add_action( 'admin_init', array( $this, 'setup_default_presets' ) );
        add_action( 'admin_init', array( $this, 'setup_default_settings' ) );

        // Admin assets.
        add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_assets' ) );

        // Product data.
        add_filter( 'woocommerce_product_data_tabs', array( $this, 'add_product_data_tab' ) );
        add_action( 'woocommerce_product_data_panels', array( $this, 'add_product_data_fields' ) );
        add_action( 'woocommerce_admin_process_product_object', array( $this, 'save_product_data_fields' ), 10, 1 );

        // Term meta (cats/tags).
        add_action( 'product_cat_add_form_fields', array( $this, 'add_term_fields' ) );
        add_action( 'product_cat_edit_form_fields', array( $this, 'edit_term_fields' ) );
        add_action( 'created_product_cat', array( $this, 'save_term_fields' ), 10, 1 );
        add_action( 'edited_product_cat', array( $this, 'save_term_fields' ), 10, 1 );

        add_action( 'product_tag_add_form_fields', array( $this, 'add_term_fields' ) );
        add_action( 'product_tag_edit_form_fields', array( $this, 'edit_term_fields' ) );
        add_action( 'created_product_tag', array( $this, 'save_term_fields' ), 10, 1 );
        add_action( 'edited_product_tag', array( $this, 'save_term_fields' ), 10, 1 );

        // Settings page.
        add_action( 'admin_menu', array( $this, 'add_settings_page' ) );
        add_action( 'admin_post_dsi_cpb_save_presets', array( $this, 'handle_presets_form' ) );
        add_action( 'admin_post_dsi_cpb_save_settings', array( $this, 'handle_settings_form' ) );

        // AJAX term search for presets (categories/tags).
        add_action( 'wp_ajax_dsi_cpb_search_terms', array( $this, 'ajax_search_terms' ) );

        // Frontend.
        add_action( 'woocommerce_before_shop_loop_item_title', array( $this, 'output_product_badge' ), 5 );
        add_action( 'woocommerce_before_single_product_summary', array( $this, 'output_product_badge' ), 5 );

        // Hide sale badge.
        add_filter( 'woocommerce_sale_flash', array( $this, 'maybe_hide_sale_flash' ), 10, 3 );

        // Styles.
        add_action( 'wp_head', array( $this, 'inline_styles' ) );
    }

    /* -------------------------------------------------------------------------
     * Defaults & helpers
     * ---------------------------------------------------------------------- */

    public function setup_default_presets() {
        $presets = get_option( self::OPTION_PRESETS, null );
        if ( $presets === null ) {
            $default = array(
                'New Product',
                'New Arrival',
                'Clearance',
                'Limited Time',
                'Online Exclusive',
            );
            update_option( self::OPTION_PRESETS, $default );
        }
    }

    public function setup_default_settings() {
        $settings = get_option( self::OPTION_SETTINGS, null );
        if ( $settings === null ) {
            $settings = array(
                'default_position'       => 'top-left',
                'default_case'           => 'as-entered',
                'hide_sale_with_badge'   => 'no',
            );
            update_option( self::OPTION_SETTINGS, $settings );
        }
    }

    public function get_settings() {
        $settings = get_option( self::OPTION_SETTINGS, array() );
        if ( ! is_array( $settings ) ) {
            $settings = array();
        }
        $defaults = array(
            'default_position'       => 'top-left',
            'default_case'           => 'as-entered',
            'hide_sale_with_badge'   => 'no',
        );
        return wp_parse_args( $settings, $defaults );
    }

    /**
     * Normalize presets into structured arrays.
     */
    public function get_presets() {
        $presets = get_option( self::OPTION_PRESETS, array() );
        if ( ! is_array( $presets ) ) {
            $presets = array();
        }

        // Back compat: simple string array.
        if ( ! empty( $presets ) && isset( $presets[0] ) && ! is_array( $presets[0] ) ) {
            $converted = array();
            foreach ( $presets as $label ) {
                $label = (string) $label;
                if ( $label === '' ) {
                    continue;
                }
                $converted[] = array(
                    'id'         => uniqid( 'preset_', true ),
                    'label'      => $label,
                    'bg_color'   => '',
                    'text_color' => '',
                    'position'   => '',
                    'case'       => 'as-entered',
                    'hide_sale'  => 'default',
                    'categories' => array(),
                    'tags'       => array(),
                );
            }
            $presets = $converted;
            update_option( self::OPTION_PRESETS, $presets );
        }

        $normalized = array();
        foreach ( $presets as $preset ) {
            if ( ! is_array( $preset ) ) {
                continue;
            }
            if ( empty( $preset['id'] ) ) {
                $preset['id'] = uniqid( 'preset_', true );
            }
            $preset = wp_parse_args(
                $preset,
                array(
                    'id'         => uniqid( 'preset_', true ),
                    'label'      => '',
                    'bg_color'   => '',
                    'text_color' => '',
                    'position'   => '',
                    'case'       => 'as-entered',
                    'hide_sale'  => 'default',
                    'categories' => array(),
                    'tags'       => array(),
                )
            );
            $preset['categories'] = array_map( 'absint', (array) $preset['categories'] );
            $preset['tags']       = array_map( 'absint', (array) $preset['tags'] );
            $normalized[]         = $preset;
        }

        return $normalized;
    }

    public function get_presets_indexed() {
        $indexed = array();
        foreach ( $this->get_presets() as $preset ) {
            $indexed[ $preset['id'] ] = $preset;
        }
        return $indexed;
    }

    public function get_position_options() {
        return array(
            'top-left'     => __( 'Top left', 'dsi-custom-product-badges' ),
            'top-right'    => __( 'Top right', 'dsi-custom-product-badges' ),
            'bottom-left'  => __( 'Bottom left', 'dsi-custom-product-badges' ),
            'bottom-right' => __( 'Bottom right', 'dsi-custom-product-badges' ),
        );
    }

    public function get_case_options() {
        return array(
            'as-entered' => __( 'As entered', 'dsi-custom-product-badges' ),
            'upper'      => __( 'UPPERCASE', 'dsi-custom-product-badges' ),
            'lower'      => __( 'lowercase', 'dsi-custom-product-badges' ),
            'title'      => __( 'Title Case', 'dsi-custom-product-badges' ),
        );
    }

    public function transform_text_case( $text, $case_mode ) {
        $text = (string) $text;
        switch ( $case_mode ) {
            case 'upper':
                return function_exists( 'mb_strtoupper' ) ? mb_strtoupper( $text ) : strtoupper( $text );
            case 'lower':
                return function_exists( 'mb_strtolower' ) ? mb_strtolower( $text ) : strtolower( $text );
            case 'title':
                if ( function_exists( 'mb_convert_case' ) ) {
                    return mb_convert_case( $text, MB_CASE_TITLE );
                } else {
                    return ucwords( strtolower( $text ) );
                }
            case 'as-entered':
            default:
                return $text;
        }
    }

    /* -------------------------------------------------------------------------
     * Admin assets
     * ---------------------------------------------------------------------- */

    public function enqueue_admin_assets( $hook ) {
        // Simple: always load on admin to avoid conditional quirks.
        wp_enqueue_style( 'wp-color-picker' );
        wp_enqueue_script(
            'dsi-cpb-admin',
            plugins_url( 'assets/admin.js', __FILE__ ),
            array( 'wp-color-picker', 'jquery' ),
            '1.3.0',
            true
        );

        // Select2 / SelectWoo if available for AJAX term selectors.
        if ( wp_script_is( 'selectWoo', 'registered' ) ) {
            wp_enqueue_script( 'selectWoo' );
            wp_enqueue_style( 'select2' );
        } elseif ( wp_script_is( 'select2', 'registered' ) ) {
            wp_enqueue_script( 'select2' );
            wp_enqueue_style( 'select2' );
        }

        wp_localize_script(
            'dsi-cpb-admin',
            'DSI_CPB',
            array(
                'ajax_url' => admin_url( 'admin-ajax.php' ),
                'nonce'    => wp_create_nonce( 'dsi_cpb_term_search' ),
            )
        );

        // Admin CSS for presets table readability.
        $css = '
            .dsi-cpb-presets-table {
                width: 100%;
                table-layout: fixed;
            }
            .dsi-cpb-presets-table th,
            .dsi-cpb-presets-table td {
                vertical-align: top;
            }
            .dsi-cpb-presets-table th:nth-child(1),
            .dsi-cpb-presets-table td:nth-child(1) {
                width: 16%;
            }
            .dsi-cpb-presets-table th:nth-child(2),
            .dsi-cpb-presets-table th:nth-child(3),
            .dsi-cpb-presets-table td:nth-child(2),
            .dsi-cpb-presets-table td:nth-child(3) {
                width: 10%;
            }
            .dsi-cpb-presets-table th:nth-child(4),
            .dsi-cpb-presets-table th:nth-child(5),
            .dsi-cpb-presets-table td:nth-child(4),
            .dsi-cpb-presets-table td:nth-child(5) {
                width: 12%;
            }
            .dsi-cpb-presets-table th:nth-child(6),
            .dsi-cpb-presets-table td:nth-child(6) {
                width: 10%;
            }
            .dsi-cpb-presets-table th:nth-child(7),
            .dsi-cpb-presets-table th:nth-child(8),
            .dsi-cpb-presets-table td:nth-child(7),
            .dsi-cpb-presets-table td:nth-child(8) {
                width: 15%;
            }
            .dsi-cpb-presets-table th:nth-child(9),
            .dsi-cpb-presets-table td:nth-child(9) {
                width: 4%;
                text-align:center;
            }
            .dsi-cpb-presets-table input[type="text"] {
                width: 100%;
            }
            .dsi-cpb-presets-table .dsi-term-select {
                width: 100%;
            }
            .dsi-cpb-presets-table .select2-container {
                width: 100% !important;
            }
        ';
        wp_add_inline_style( 'wp-color-picker', $css );
    }

    /* -------------------------------------------------------------------------
     * Product data tab & fields
     * ---------------------------------------------------------------------- */

    public function add_product_data_tab( $tabs ) {
        $tabs['dsi_badge'] = array(
            'label'  => __( 'Badge', 'dsi-custom-product-badges' ),
            'target' => 'dsi_badge_product_data',
            'class'  => array(),
        );
        return $tabs;
    }

    public function add_product_data_fields() {
        global $post;

        $product_id   = $post->ID;
        $enabled      = get_post_meta( $product_id, '_dsi_badge_enabled', true );
        $badge_text   = get_post_meta( $product_id, '_dsi_badge_text', true );
        $badge_color  = get_post_meta( $product_id, '_dsi_badge_color', true );
        $text_color   = get_post_meta( $product_id, '_dsi_badge_text_color', true );
        $badge_pos    = get_post_meta( $product_id, '_dsi_badge_position', true );
        $badge_case   = get_post_meta( $product_id, '_dsi_badge_case', true );
        $hide_sale    = get_post_meta( $product_id, '_dsi_badge_hide_sale', true );

        $presets_indexed = $this->get_presets_indexed();
        $settings        = $this->get_settings();

        $positions = $this->get_position_options();
        $cases     = $this->get_case_options();

        $preset_options   = array( '' => __( '— None / Custom —', 'dsi-custom-product-badges' ) );
        $selected_preset  = get_post_meta( $product_id, '_dsi_badge_preset', true );

        foreach ( $presets_indexed as $id => $preset ) {
            $preset_options[ $id ] = $preset['label'];
        }

        ?>
        <div id="dsi_badge_product_data" class="panel woocommerce_options_panel">
            <div class="options_group">
                <?php
                woocommerce_wp_checkbox( array(
                    'id'          => '_dsi_badge_enabled',
                    'label'       => __( 'Enable Custom Badge', 'dsi-custom-product-badges' ),
                    'description' => __( 'Show a custom badge for this product.', 'dsi-custom-product-badges' ),
                    'value'       => $enabled === 'yes' ? 'yes' : 'no',
                ) );

                woocommerce_wp_select( array(
                    'id'          => '_dsi_badge_preset',
                    'label'       => __( 'Badge Preset', 'dsi-custom-product-badges' ),
                    'description' => __( 'Choose a preset badge configuration or use custom settings below.', 'dsi-custom-product-badges' ),
                    'options'     => $preset_options,
                    'value'       => $selected_preset,
                ) );

                woocommerce_wp_text_input( array(
                    'id'          => '_dsi_badge_text',
                    'label'       => __( 'Custom Badge Text', 'dsi-custom-product-badges' ),
                    'desc_tip'    => true,
                    'description' => __( 'Text to display on the badge. If a preset is selected, its label will be used unless you override it here.', 'dsi-custom-product-badges' ),
                    'value'       => $badge_text,
                ) );

                woocommerce_wp_text_input( array(
                    'id'          => '_dsi_badge_color',
                    'label'       => __( 'Badge Background Color', 'dsi-custom-product-badges' ),
                    'desc_tip'    => true,
                    'description' => __( 'Any valid CSS color (e.g. #ff0000). Leave blank to use preset or global default.', 'dsi-custom-product-badges' ),
                    'type'        => 'text',
                    'value'       => $badge_color,
                    'class'       => 'dsi-color-field short',
                ) );

                woocommerce_wp_text_input( array(
                    'id'          => '_dsi_badge_text_color',
                    'label'       => __( 'Badge Text Color', 'dsi-custom-product-badges' ),
                    'desc_tip'    => true,
                    'description' => __( 'Any valid CSS color for the text. Leave blank to use preset or default.', 'dsi-custom-product-badges' ),
                    'type'        => 'text',
                    'value'       => $text_color,
                    'class'       => 'dsi-color-field short',
                ) );

                woocommerce_wp_select( array(
                    'id'          => '_dsi_badge_position',
                    'label'       => __( 'Badge Position', 'dsi-custom-product-badges' ),
                    'description' => sprintf(
                        __( 'Override preset/global badge position. Global default: %s.', 'dsi-custom-product-badges' ),
                        isset( $positions[ $settings['default_position'] ] ) ? $positions[ $settings['default_position'] ] : $settings['default_position']
                    ),
                    'options'     => array( '' => __( 'Use preset/global default', 'dsi-custom-product-badges' ) ) + $positions,
                    'value'       => $badge_pos,
                ) );

                // Case selection with "buttons"
                echo '<p class="form-field _dsi_badge_case_field">';
                echo '<label for="_dsi_badge_case">' . esc_html__( 'Badge Text Case', 'dsi-custom-product-badges' ) . '</label>';
                echo '<span class="dsi-case-buttons" data-target="#_dsi_badge_case">';
                $current_case = $badge_case ? $badge_case : '';
                echo '<input type="hidden" id="_dsi_badge_case" name="_dsi_badge_case" value="' . esc_attr( $current_case ) . '" />';
                foreach ( $cases as $key => $label ) {
                    $button_class = 'button';
                    if ( $current_case === $key ) {
                        $button_class .= ' button-primary';
                    }
                    echo '<button type="button" class="' . esc_attr( $button_class ) . '" data-case="' . esc_attr( $key ) . '">' . esc_html( $label ) . '</button> ';
                }
                echo '</span>';
                echo '<span class="description">' . esc_html__( 'Choose how the badge text should be cased. Leave unset to use preset/global default.', 'dsi-custom-product-badges' ) . '</span>';
                echo '</p>';

                // Hide sale badge override
                echo '<p class="form-field _dsi_badge_hide_sale_field">';
                echo '<label for="_dsi_badge_hide_sale">' . esc_html__( 'Hide Sale Badge', 'dsi-custom-product-badges' ) . '</label>';
                echo '<select id="_dsi_badge_hide_sale" name="_dsi_badge_hide_sale">';
                echo '<option value="">' . esc_html__( 'Use preset/global default', 'dsi-custom-product-badges' ) . '</option>';
                echo '<option value="yes"' . selected( $hide_sale, 'yes', false ) . '>' . esc_html__( 'Yes – hide WooCommerce Sale badge', 'dsi-custom-product-badges' ) . '</option>';
                echo '<option value="no"' . selected( $hide_sale, 'no', false ) . '>' . esc_html__( 'No – always show WooCommerce Sale badge', 'dsi-custom-product-badges' ) . '</option>';
                echo '</select>';
                echo '</p>';
                ?>
            </div>
        </div>
        <?php
    }

    public function save_product_data_fields( $product ) {
        if ( ! $product instanceof WC_Product ) {
            return;
        }

        $product_id = $product->get_id();

        $enabled = isset( $_POST['_dsi_badge_enabled'] ) && $_POST['_dsi_badge_enabled'] === 'yes' ? 'yes' : 'no';
        update_post_meta( $product_id, '_dsi_badge_enabled', $enabled );

        $preset = isset( $_POST['_dsi_badge_preset'] ) ? sanitize_text_field( wp_unslash( $_POST['_dsi_badge_preset'] ) ) : '';
        update_post_meta( $product_id, '_dsi_badge_preset', $preset );

        $custom_text = isset( $_POST['_dsi_badge_text'] ) ? sanitize_text_field( wp_unslash( $_POST['_dsi_badge_text'] ) ) : '';
        update_post_meta( $product_id, '_dsi_badge_text', $custom_text );

        $color = isset( $_POST['_dsi_badge_color'] ) ? sanitize_text_field( wp_unslash( $_POST['_dsi_badge_color'] ) ) : '';
        update_post_meta( $product_id, '_dsi_badge_color', $color );

        $text_color = isset( $_POST['_dsi_badge_text_color'] ) ? sanitize_text_field( wp_unslash( $_POST['_dsi_badge_text_color'] ) ) : '';
        update_post_meta( $product_id, '_dsi_badge_text_color', $text_color );

        $position = isset( $_POST['_dsi_badge_position'] ) ? sanitize_text_field( wp_unslash( $_POST['_dsi_badge_position'] ) ) : '';
        update_post_meta( $product_id, '_dsi_badge_position', $position );

        $case = isset( $_POST['_dsi_badge_case'] ) ? sanitize_text_field( wp_unslash( $_POST['_dsi_badge_case'] ) ) : '';
        update_post_meta( $product_id, '_dsi_badge_case', $case );

        $hide_sale = isset( $_POST['_dsi_badge_hide_sale'] ) ? sanitize_text_field( wp_unslash( $_POST['_dsi_badge_hide_sale'] ) ) : '';
        update_post_meta( $product_id, '_dsi_badge_hide_sale', $hide_sale );
    }

    /* -------------------------------------------------------------------------
     * Term meta
     * ---------------------------------------------------------------------- */

    public function add_term_fields( $taxonomy ) {
        $positions = $this->get_position_options();
        $cases     = $this->get_case_options();
        ?>
        <div class="form-field">
            <label for="dsi_badge_text"><?php esc_html_e( 'Badge Text', 'dsi-custom-product-badges' ); ?></label>
            <input type="text" name="dsi_badge_text" id="dsi_badge_text" value="" />
            <p class="description"><?php esc_html_e( 'Default badge text for products in this category/tag (if product has no custom badge or preset match).', 'dsi-custom-product-badges' ); ?></p>
        </div>
        <div class="form-field">
            <label for="dsi_badge_color"><?php esc_html_e( 'Badge Background Color', 'dsi-custom-product-badges' ); ?></label>
            <input type="text" name="dsi_badge_color" id="dsi_badge_color" value="" class="dsi-color-field" />
            <p class="description"><?php esc_html_e( 'Default badge background color for products in this category/tag.', 'dsi-custom-product-badges' ); ?></p>
        </div>
        <div class="form-field">
            <label for="dsi_badge_text_color"><?php esc_html_e( 'Badge Text Color', 'dsi-custom-product-badges' ); ?></label>
            <input type="text" name="dsi_badge_text_color" id="dsi_badge_text_color" value="" class="dsi-color-field" />
            <p class="description"><?php esc_html_e( 'Default badge text color for products in this category/tag.', 'dsi-custom-product-badges' ); ?></p>
        </div>
        <div class="form-field">
            <label for="dsi_badge_position"><?php esc_html_e( 'Badge Position', 'dsi-custom-product-badges' ); ?></label>
            <select name="dsi_badge_position" id="dsi_badge_position">
                <option value=""><?php esc_html_e( 'Use preset/global default', 'dsi-custom-product-badges' ); ?></option>
                <?php foreach ( $positions as $key => $label ) : ?>
                    <option value="<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $label ); ?></option>
                <?php endforeach; ?>
            </select>
            <p class="description"><?php esc_html_e( 'Default badge position for products in this category/tag.', 'dsi-custom-product-badges' ); ?></p>
        </div>
        <div class="form-field">
            <label><?php esc_html_e( 'Badge Text Case', 'dsi-custom-product-badges' ); ?></label>
            <span class="dsi-case-buttons" data-target="#dsi_badge_case">
                <input type="hidden" id="dsi_badge_case" name="dsi_badge_case" value="" />
                <?php foreach ( $cases as $key => $label ) : ?>
                    <button type="button" class="button" data-case="<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $label ); ?></button>
                <?php endforeach; ?>
            </span>
            <p class="description"><?php esc_html_e( 'Default case for the badge text in this category/tag.', 'dsi-custom-product-badges' ); ?></p>
        </div>
        <?php
    }

    public function edit_term_fields( $term ) {
        $badge_text = get_term_meta( $term->term_id, 'dsi_badge_text', true );
        $badge_color = get_term_meta( $term->term_id, 'dsi_badge_color', true );
        $text_color  = get_term_meta( $term->term_id, 'dsi_badge_text_color', true );
        $badge_pos   = get_term_meta( $term->term_id, 'dsi_badge_position', true );
        $badge_case  = get_term_meta( $term->term_id, 'dsi_badge_case', true );

        $positions = $this->get_position_options();
        $cases     = $this->get_case_options();
        ?>
        <tr class="form-field">
            <th scope="row" valign="top">
                <label for="dsi_badge_text"><?php esc_html_e( 'Badge Text', 'dsi-custom-product-badges' ); ?></label>
            </th>
            <td>
                <input type="text" name="dsi_badge_text" id="dsi_badge_text" value="<?php echo esc_attr( $badge_text ); ?>" />
                <p class="description"><?php esc_html_e( 'Default badge text for products in this category/tag (if product has no custom badge or preset match).', 'dsi-custom-product-badges' ); ?></p>
            </td>
        </tr>
        <tr class="form-field">
            <th scope="row" valign="top">
                <label for="dsi_badge_color"><?php esc_html_e( 'Badge Background Color', 'dsi-custom-product-badges' ); ?></label>
            </th>
            <td>
                <input type="text" name="dsi_badge_color" id="dsi_badge_color" class="dsi-color-field" value="<?php echo esc_attr( $badge_color ); ?>" />
                <p class="description"><?php esc_html_e( 'Default badge background color for products in this category/tag.', 'dsi-custom-product-badges' ); ?></p>
            </td>
        </tr>
        <tr class="form-field">
            <th scope="row" valign="top">
                <label for="dsi_badge_text_color"><?php esc_html_e( 'Badge Text Color', 'dsi-custom-product-badges' ); ?></label>
            </th>
            <td>
                <input type="text" name="dsi_badge_text_color" id="dsi_badge_text_color" class="dsi-color-field" value="<?php echo esc_attr( $text_color ); ?>" />
                <p class="description"><?php esc_html_e( 'Default badge text color for products in this category/tag.', 'dsi-custom-product-badges' ); ?></p>
            </td>
        </tr>
        <tr class="form-field">
            <th scope="row" valign="top">
                <label for="dsi_badge_position"><?php esc_html_e( 'Badge Position', 'dsi-custom-product-badges' ); ?></label>
            </th>
            <td>
                <select name="dsi_badge_position" id="dsi_badge_position">
                    <option value=""><?php esc_html_e( 'Use preset/global default', 'dsi-custom-product-badges' ); ?></option>
                    <?php foreach ( $positions as $key => $label ) : ?>
                        <option value="<?php echo esc_attr( $key ); ?>" <?php selected( $badge_pos, $key ); ?>><?php echo esc_html( $label ); ?></option>
                    <?php endforeach; ?>
                </select>
                <p class="description"><?php esc_html_e( 'Default badge position for products in this category/tag.', 'dsi-custom-product-badges' ); ?></p>
            </td>
        </tr>
        <tr class="form-field">
            <th scope="row" valign="top">
                <label><?php esc_html_e( 'Badge Text Case', 'dsi-custom-product-badges' ); ?></label>
            </th>
            <td>
                <span class="dsi-case-buttons" data-target="#dsi_badge_case">
                    <input type="hidden" id="dsi_badge_case" name="dsi_badge_case" value="<?php echo esc_attr( $badge_case ); ?>" />
                    <?php foreach ( $cases as $key => $label ) : ?>
                        <?php $button_class = 'button' . ( $badge_case === $key ? ' button-primary' : '' ); ?>
                        <button type="button" class="<?php echo esc_attr( $button_class ); ?>" data-case="<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $label ); ?></button>
                    <?php endforeach; ?>
                </span>
                <p class="description"><?php esc_html_e( 'Default case for the badge text in this category/tag.', 'dsi-custom-product-badges' ); ?></p>
            </td>
        </tr>
        <?php
    }

    public function save_term_fields( $term_id ) {
        if ( isset( $_POST['dsi_badge_text'] ) ) {
            $text = sanitize_text_field( wp_unslash( $_POST['dsi_badge_text'] ) );
            update_term_meta( $term_id, 'dsi_badge_text', $text );
        }

        if ( isset( $_POST['dsi_badge_color'] ) ) {
            $color = sanitize_text_field( wp_unslash( $_POST['dsi_badge_color'] ) );
            update_term_meta( $term_id, 'dsi_badge_color', $color );
        }

        if ( isset( $_POST['dsi_badge_text_color'] ) ) {
            $text_color = sanitize_text_field( wp_unslash( $_POST['dsi_badge_text_color'] ) );
            update_term_meta( $term_id, 'dsi_badge_text_color', $text_color );
        }

        if ( isset( $_POST['dsi_badge_position'] ) ) {
            $position = sanitize_text_field( wp_unslash( $_POST['dsi_badge_position'] ) );
            update_term_meta( $term_id, 'dsi_badge_position', $position );
        }

        if ( isset( $_POST['dsi_badge_case'] ) ) {
            $case = sanitize_text_field( wp_unslash( $_POST['dsi_badge_case'] ) );
            update_term_meta( $term_id, 'dsi_badge_case', $case );
        }
    }

    /* -------------------------------------------------------------------------
     * Settings page
     * ---------------------------------------------------------------------- */

    public function add_settings_page() {
        add_submenu_page(
            'woocommerce',
            __( 'Product Badges', 'dsi-custom-product-badges' ),
            __( 'Product Badges', 'dsi-custom-product-badges' ),
            'manage_woocommerce',
            'dsi-custom-product-badges',
            array( $this, 'render_settings_page' )
        );
    }

    public function render_settings_page() {
        if ( ! current_user_can( 'manage_woocommerce' ) ) {
            return;
        }

        $presets   = $this->get_presets();
        $settings  = $this->get_settings();
        $positions = $this->get_position_options();
        $cases     = $this->get_case_options();
        ?>
        <div class="wrap">
            <h1><?php esc_html_e( 'DSI Custom Product Badges', 'dsi-custom-product-badges' ); ?></h1>

            <h2 class="nav-tab-wrapper">
                <a href="#dsi-cpb-presets" class="nav-tab nav-tab-active"><?php esc_html_e( 'Badge Presets', 'dsi-custom-product-badges' ); ?></a>
                <a href="#dsi-cpb-settings" class="nav-tab"><?php esc_html_e( 'Global Settings', 'dsi-custom-product-badges' ); ?></a>
            </h2>

            <div id="dsi-cpb-presets" class="dsi-cpb-tab-panel" style="margin-top:20px;">
                <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
                    <?php wp_nonce_field( 'dsi_cpb_save_presets', 'dsi_cpb_nonce' ); ?>
                    <input type="hidden" name="action" value="dsi_cpb_save_presets" />

                    <h2><?php esc_html_e( 'Badge Presets', 'dsi-custom-product-badges' ); ?></h2>

                    <table class="widefat striped dsi-cpb-presets-table">
                        <thead>
                        <tr>
                            <th><?php esc_html_e( 'Label', 'dsi-custom-product-badges' ); ?></th>
                            <th><?php esc_html_e( 'BG Color', 'dsi-custom-product-badges' ); ?></th>
                            <th><?php esc_html_e( 'Text Color', 'dsi-custom-product-badges' ); ?></th>
                            <th><?php esc_html_e( 'Position', 'dsi-custom-product-badges' ); ?></th>
                            <th><?php esc_html_e( 'Case', 'dsi-custom-product-badges' ); ?></th>
                            <th><?php esc_html_e( 'Hide Sale Badge', 'dsi-custom-product-badges' ); ?></th>
                            <th><?php esc_html_e( 'Categories', 'dsi-custom-product-badges' ); ?></th>
                            <th><?php esc_html_e( 'Tags', 'dsi-custom-product-badges' ); ?></th>
                            <th><?php esc_html_e( 'Delete', 'dsi-custom-product-badges' ); ?></th>
                        </tr>
                        </thead>
                        <tbody>
                        <?php
                        if ( ! empty( $presets ) ) :
                            foreach ( $presets as $preset ) :
                                $id         = $preset['id'];
                                $label      = $preset['label'];
                                $bg_color   = $preset['bg_color'];
                                $text_color = $preset['text_color'];
                                $position   = $preset['position'];
                                $case       = $preset['case'];
                                $hide_sale  = $preset['hide_sale'];
                                $cats       = (array) $preset['categories'];
                                $tags       = (array) $preset['tags'];

                                $cat_terms = array();
                                foreach ( $cats as $term_id ) {
                                    $term = get_term( $term_id, 'product_cat' );
                                    if ( $term && ! is_wp_error( $term ) ) {
                                        $cat_terms[] = $term;
                                    }
                                }

                                $tag_terms = array();
                                foreach ( $tags as $term_id ) {
                                    $term = get_term( $term_id, 'product_tag' );
                                    if ( $term && ! is_wp_error( $term ) ) {
                                        $tag_terms[] = $term;
                                    }
                                }
                                ?>
                                <tr>
                                    <td>
                                        <input type="text" name="presets[<?php echo esc_attr( $id ); ?>][label]" value="<?php echo esc_attr( $label ); ?>" />
                                    </td>
                                    <td>
                                        <input type="text" class="dsi-color-field" name="presets[<?php echo esc_attr( $id ); ?>][bg_color]" value="<?php echo esc_attr( $bg_color ); ?>" />
                                    </td>
                                    <td>
                                        <input type="text" class="dsi-color-field" name="presets[<?php echo esc_attr( $id ); ?>][text_color]" value="<?php echo esc_attr( $text_color ); ?>" />
                                    </td>
                                    <td>
                                        <select name="presets[<?php echo esc_attr( $id ); ?>][position]">
                                            <option value=""><?php esc_html_e( 'Use global default', 'dsi-custom-product-badges' ); ?></option>
                                            <?php foreach ( $positions as $key => $p_label ) : ?>
                                                <option value="<?php echo esc_attr( $key ); ?>" <?php selected( $position, $key ); ?>><?php echo esc_html( $p_label ); ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </td>
                                    <td>
                                        <select name="presets[<?php echo esc_attr( $id ); ?>][case]">
                                            <option value=""><?php esc_html_e( 'Use global default', 'dsi-custom-product-badges' ); ?></option>
                                            <?php foreach ( $cases as $key => $c_label ) : ?>
                                                <option value="<?php echo esc_attr( $key ); ?>" <?php selected( $case, $key ); ?>><?php echo esc_html( $c_label ); ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </td>
                                    <td>
                                        <select name="presets[<?php echo esc_attr( $id ); ?>][hide_sale]">
                                            <option value="default" <?php selected( $hide_sale, 'default' ); ?>><?php esc_html_e( 'Use global default', 'dsi-custom-product-badges' ); ?></option>
                                            <option value="yes" <?php selected( $hide_sale, 'yes' ); ?>><?php esc_html_e( 'Yes – hide Sale badge', 'dsi-custom-product-badges' ); ?></option>
                                            <option value="no" <?php selected( $hide_sale, 'no' ); ?>><?php esc_html_e( 'No – show Sale badge', 'dsi-custom-product-badges' ); ?></option>
                                        </select>
                                    </td>
                                    <td>
                                        <select class="dsi-term-select" multiple="multiple" name="presets[<?php echo esc_attr( $id ); ?>][categories][]" data-taxonomy="product_cat" data-placeholder="<?php esc_attr_e( 'Select categories…', 'dsi-custom-product-badges' ); ?>">
                                            <?php foreach ( $cat_terms as $term ) : ?>
                                                <option value="<?php echo esc_attr( $term->term_id ); ?>" selected="selected"><?php echo esc_html( $term->name ); ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </td>
                                    <td>
                                        <select class="dsi-term-select" multiple="multiple" name="presets[<?php echo esc_attr( $id ); ?>][tags][]" data-taxonomy="product_tag" data-placeholder="<?php esc_attr_e( 'Select tags…', 'dsi-custom-product-badges' ); ?>">
                                            <?php foreach ( $tag_terms as $term ) : ?>
                                                <option value="<?php echo esc_attr( $term->term_id ); ?>" selected="selected"><?php echo esc_html( $term->name ); ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </td>
                                    <td>
                                        <input type="checkbox" name="delete_presets[]" value="<?php echo esc_attr( $id ); ?>" />
                                    </td>
                                </tr>
                                <?php
                            endforeach;
                        else :
                            ?>
                            <tr>
                                <td colspan="9"><?php esc_html_e( 'No presets defined yet.', 'dsi-custom-product-badges' ); ?></td>
                            </tr>
                        <?php endif; ?>
                        </tbody>
                    </table>

                    <h3 style="margin-top:20px;"><?php esc_html_e( 'Add New Preset', 'dsi-custom-product-badges' ); ?></h3>
                    <p>
                        <label for="new_preset_label"><?php esc_html_e( 'Label', 'dsi-custom-product-badges' ); ?></label><br />
                        <input type="text" name="new_preset_label" id="new_preset_label" value="" style="width: 300px;" />
                    </p>

                    <p style="margin-top:20px;">
                        <button type="submit" class="button button-primary"><?php esc_html_e( 'Save Presets', 'dsi-custom-product-badges' ); ?></button>
                    </p>
                </form>
            </div>

            <div id="dsi-cpb-settings" class="dsi-cpb-tab-panel" style="margin-top:20px; display:none;">
                <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
                    <?php wp_nonce_field( 'dsi_cpb_save_settings', 'dsi_cpb_settings_nonce' ); ?>
                    <input type="hidden" name="action" value="dsi_cpb_save_settings" />

                    <h2><?php esc_html_e( 'Global Settings', 'dsi-custom-product-badges' ); ?></h2>

                    <table class="form-table">
                        <tr>
                            <th scope="row">
                                <label for="dsi_default_position"><?php esc_html_e( 'Default Badge Position', 'dsi-custom-product-badges' ); ?></label>
                            </th>
                            <td>
                                <select name="default_position" id="dsi_default_position">
                                    <?php foreach ( $positions as $key => $label ) : ?>
                                        <option value="<?php echo esc_attr( $key ); ?>" <?php selected( $settings['default_position'], $key ); ?>><?php echo esc_html( $label ); ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <p class="description"><?php esc_html_e( 'Default position for badges when no product, preset, or term override exists.', 'dsi-custom-product-badges' ); ?></p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row">
                                <label for="dsi_default_case"><?php esc_html_e( 'Default Badge Text Case', 'dsi-custom-product-badges' ); ?></label>
                            </th>
                            <td>
                                <select name="default_case" id="dsi_default_case">
                                    <?php foreach ( $cases as $key => $label ) : ?>
                                        <option value="<?php echo esc_attr( $key ); ?>" <?php selected( $settings['default_case'], $key ); ?>><?php echo esc_html( $label ); ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <p class="description"><?php esc_html_e( 'Default case for badge text when no preset, term, or product override exists.', 'dsi-custom-product-badges' ); ?></p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row">
                                <label for="dsi_hide_sale_with_badge"><?php esc_html_e( 'Hide Sale Badge When Custom Badge Is Shown (Global Default)', 'dsi-custom-product-badges' ); ?></label>
                            </th>
                            <td>
                                <label>
                                    <input type="checkbox" name="hide_sale_with_badge" id="dsi_hide_sale_with_badge" value="yes" <?php checked( $settings['hide_sale_with_badge'], 'yes' ); ?> />
                                    <?php esc_html_e( 'Hide the default WooCommerce "Sale" badge if a DSI badge is displayed and the preset/product does not override this.', 'dsi-custom-product-badges' ); ?>
                                </label>
                            </td>
                        </tr>
                    </table>

                    <p style="margin-top:20px;">
                        <button type="submit" class="button button-primary"><?php esc_html_e( 'Save Settings', 'dsi-custom-product-badges' ); ?></button>
                    </p>
                </form>
            </div>

            <script>
                (function($){
                    $(document).on('click', '.nav-tab-wrapper a', function(e){
                        e.preventDefault();
                        var target = $(this).attr('href');
                        $('.nav-tab-wrapper a').removeClass('nav-tab-active');
                        $(this).addClass('nav-tab-active');
                        $('.dsi-cpb-tab-panel').hide();
                        $(target).show();
                    });
                })(jQuery);
            </script>
        </div>
        <?php
    }

    public function handle_presets_form() {
        if ( ! current_user_can( 'manage_woocommerce' ) ) {
            wp_die( esc_html__( 'You do not have permission to do this.', 'dsi-custom-product-badges' ) );
        }

        check_admin_referer( 'dsi_cpb_save_presets', 'dsi_cpb_nonce' );

        $positions = $this->get_position_options();
        $cases     = $this->get_case_options();

        $new_presets = array();

        if ( isset( $_POST['presets'] ) && is_array( $_POST['presets'] ) ) {
            $delete_list = array();
            if ( isset( $_POST['delete_presets'] ) && is_array( $_POST['delete_presets'] ) ) {
                $delete_list = array_map( 'sanitize_text_field', wp_unslash( $_POST['delete_presets'] ) );
            }

            foreach ( $_POST['presets'] as $id => $data ) {
                $id = sanitize_text_field( $id );

                if ( in_array( $id, $delete_list, true ) ) {
                    continue;
                }

                $label = isset( $data['label'] ) ? sanitize_text_field( wp_unslash( $data['label'] ) ) : '';
                if ( $label === '' ) {
                    continue;
                }

                $bg_color   = isset( $data['bg_color'] ) ? sanitize_text_field( wp_unslash( $data['bg_color'] ) ) : '';
                $text_color = isset( $data['text_color'] ) ? sanitize_text_field( wp_unslash( $data['text_color'] ) ) : '';

                $position   = isset( $data['position'] ) ? sanitize_text_field( wp_unslash( $data['position'] ) ) : '';
                if ( $position && ! array_key_exists( $position, $positions ) ) {
                    $position = '';
                }

                $case = isset( $data['case'] ) ? sanitize_text_field( wp_unslash( $data['case'] ) ) : '';
                if ( $case && ! array_key_exists( $case, $cases ) ) {
                    $case = '';
                }

                $hide_sale = isset( $data['hide_sale'] ) ? sanitize_text_field( wp_unslash( $data['hide_sale'] ) ) : 'default';
                if ( ! in_array( $hide_sale, array( 'default', 'yes', 'no' ), true ) ) {
                    $hide_sale = 'default';
                }

                $categories = array();
                if ( isset( $data['categories'] ) && is_array( $data['categories'] ) ) {
                    foreach ( $data['categories'] as $term_id ) {
                        $categories[] = absint( $term_id );
                    }
                }

                $tags = array();
                if ( isset( $data['tags'] ) && is_array( $data['tags'] ) ) {
                    foreach ( $data['tags'] as $term_id ) {
                        $tags[] = absint( $term_id );
                    }
                }

                $new_presets[] = array(
                    'id'         => $id ? $id : uniqid( 'preset_', true ),
                    'label'      => $label,
                    'bg_color'   => $bg_color,
                    'text_color' => $text_color,
                    'position'   => $position,
                    'case'       => $case ? $case : 'as-entered',
                    'hide_sale'  => $hide_sale,
                    'categories' => $categories,
                    'tags'       => $tags,
                );
            }
        }

        // New preset
        if ( isset( $_POST['new_preset_label'] ) ) {
            $label = trim( sanitize_text_field( wp_unslash( $_POST['new_preset_label'] ) ) );
            if ( $label !== '' ) {
                $new_presets[] = array(
                    'id'         => uniqid( 'preset_', true ),
                    'label'      => $label,
                    'bg_color'   => '',
                    'text_color' => '',
                    'position'   => '',
                    'case'       => 'as-entered',
                    'hide_sale'  => 'default',
                    'categories' => array(),
                    'tags'       => array(),
                );
            }
        }

        update_option( self::OPTION_PRESETS, array_values( $new_presets ) );

        wp_redirect( add_query_arg( array( 'page' => 'dsi-custom-product-badges' ), admin_url( 'admin.php' ) ) );
        exit;
    }

    public function handle_settings_form() {
        if ( ! current_user_can( 'manage_woocommerce' ) ) {
            wp_die( esc_html__( 'You do not have permission to do this.', 'dsi-custom-product-badges' ) );
        }

        check_admin_referer( 'dsi_cpb_save_settings', 'dsi_cpb_settings_nonce' );

        $positions = $this->get_position_options();
        $cases     = $this->get_case_options();

        $default_position = isset( $_POST['default_position'] ) ? sanitize_text_field( wp_unslash( $_POST['default_position'] ) ) : 'top-left';
        if ( ! array_key_exists( $default_position, $positions ) ) {
            $default_position = 'top-left';
        }

        $default_case = isset( $_POST['default_case'] ) ? sanitize_text_field( wp_unslash( $_POST['default_case'] ) ) : 'as-entered';
        if ( ! array_key_exists( $default_case, $cases ) ) {
            $default_case = 'as-entered';
        }

        $hide_sale = ( isset( $_POST['hide_sale_with_badge'] ) && $_POST['hide_sale_with_badge'] === 'yes' ) ? 'yes' : 'no';

        $settings = array(
            'default_position'       => $default_position,
            'default_case'           => $default_case,
            'hide_sale_with_badge'   => $hide_sale,
        );

        update_option( self::OPTION_SETTINGS, $settings );

        wp_redirect( add_query_arg( array( 'page' => 'dsi-custom-product-badges' ), admin_url( 'admin.php' ) ) );
        exit;
    }

    /* -------------------------------------------------------------------------
     * AJAX term search
     * ---------------------------------------------------------------------- */

    public function ajax_search_terms() {
        check_ajax_referer( 'dsi_cpb_term_search', 'nonce' );

        if ( ! current_user_can( 'manage_woocommerce' ) ) {
            wp_send_json_error( array( 'message' => __( 'Not allowed', 'dsi-custom-product-badges' ) ) );
        }

        $taxonomy = isset( $_GET['taxonomy'] ) ? sanitize_text_field( wp_unslash( $_GET['taxonomy'] ) ) : '';
        $search   = isset( $_GET['q'] ) ? sanitize_text_field( wp_unslash( $_GET['q'] ) ) : '';

        if ( ! in_array( $taxonomy, array( 'product_cat', 'product_tag' ), true ) ) {
            wp_send_json_error( array( 'message' => __( 'Invalid taxonomy', 'dsi-custom-product-badges' ) ) );
        }

        $args = array(
            'taxonomy'   => $taxonomy,
            'hide_empty' => false,
            'number'     => 20,
        );

        if ( $search ) {
            $args['search'] = $search;
        }

        $terms = get_terms( $args );

        if ( is_wp_error( $terms ) ) {
            wp_send_json_error( array( 'message' => $terms->get_error_message() ) );
        }

        $results = array();
        foreach ( $terms as $term ) {
            $results[] = array(
                'id'   => $term->term_id,
                'text' => $term->name,
            );
        }

        wp_send_json( $results );
    }

    /* -------------------------------------------------------------------------
     * Frontend badge logic
     * ---------------------------------------------------------------------- */

    protected function find_preset_for_terms( $product_id, $cat_ids, $tag_ids ) {
        $presets = $this->get_presets();
        foreach ( $presets as $preset ) {
            $preset_cats = array_filter( array_map( 'absint', (array) $preset['categories'] ) );
            $preset_tags = array_filter( array_map( 'absint', (array) $preset['tags'] ) );

            $match = false;

            if ( $preset_cats && array_intersect( $preset_cats, $cat_ids ) ) {
                $match = true;
            }

            if ( ! $match && $preset_tags && array_intersect( $preset_tags, $tag_ids ) ) {
                $match = true;
            }

            if ( $match ) {
                return $preset;
            }
        }

        return false;
    }

    public function get_badge_for_product( $product_id ) {
        $product_id = absint( $product_id );
        if ( ! $product_id ) {
            return false;
        }

        $settings  = $this->get_settings();
        $cases     = $this->get_case_options();
        $positions = $this->get_position_options();

        $presets_indexed = $this->get_presets_indexed();

        $enabled     = get_post_meta( $product_id, '_dsi_badge_enabled', true );
        $preset_key  = get_post_meta( $product_id, '_dsi_badge_preset', true );
        $custom_text = get_post_meta( $product_id, '_dsi_badge_text', true );
        $p_bg_color  = get_post_meta( $product_id, '_dsi_badge_color', true );
        $p_text_color = get_post_meta( $product_id, '_dsi_badge_text_color', true );
        $p_position   = get_post_meta( $product_id, '_dsi_badge_position', true );
        $p_case       = get_post_meta( $product_id, '_dsi_badge_case', true );
        $p_hide_sale  = get_post_meta( $product_id, '_dsi_badge_hide_sale', true );

        $preset = null;
        if ( $preset_key ) {
            if ( isset( $presets_indexed[ $preset_key ] ) ) {
                $preset = $presets_indexed[ $preset_key ];
            } else {
                foreach ( $presets_indexed as $p ) {
                    if ( isset( $p['label'] ) && $p['label'] === $preset_key ) {
                        $preset = $p;
                        break;
                    }
                }
            }
        }

        // 1) Product-level
        if ( $enabled === 'yes' ) {
            $badge_text = '';
            if ( $preset ) {
                $badge_text = $preset['label'];
            }
            if ( $custom_text !== '' ) {
                $badge_text = $custom_text;
            }
            $badge_text = trim( (string) $badge_text );

            if ( $badge_text !== '' ) {
                $bg_color   = $p_bg_color ? $p_bg_color : ( $preset ? $preset['bg_color'] : '' );
                $text_color = $p_text_color ? $p_text_color : ( $preset ? $preset['text_color'] : '' );

                $position   = $p_position;
                if ( ! $position ) {
                    $position = $preset && ! empty( $preset['position'] ) ? $preset['position'] : $settings['default_position'];
                }

                $case_mode = $p_case;
                if ( ! $case_mode ) {
                    $case_mode = $preset && ! empty( $preset['case'] ) ? $preset['case'] : $settings['default_case'];
                }

                if ( ! array_key_exists( $case_mode, $cases ) ) {
                    $case_mode = $settings['default_case'];
                }

                $hide_sale = $p_hide_sale;
                if ( ! $hide_sale ) {
                    $hide_sale = $preset && ! empty( $preset['hide_sale'] ) ? $preset['hide_sale'] : 'default';
                }

                if ( ! in_array( $hide_sale, array( 'default', 'yes', 'no' ), true ) ) {
                    $hide_sale = 'default';
                }

                return array(
                    'text'       => $badge_text,
                    'bg_color'   => $bg_color,
                    'text_color' => $text_color,
                    'position'   => $position,
                    'case'       => $case_mode,
                    'hide_sale'  => $hide_sale,
                );
            }
        }

        // Terms
        $cat_terms = get_the_terms( $product_id, 'product_cat' );
        $tag_terms = get_the_terms( $product_id, 'product_tag' );

        $cat_ids = array();
        if ( ! empty( $cat_terms ) && ! is_wp_error( $cat_terms ) ) {
            foreach ( $cat_terms as $term ) {
                $cat_ids[] = (int) $term->term_id;
            }
        }

        $tag_ids = array();
        if ( ! empty( $tag_terms ) && ! is_wp_error( $tag_terms ) ) {
            foreach ( $tag_terms as $term ) {
                $tag_ids[] = (int) $term->term_id;
            }
        }

        // 2) Preset mapping by categories/tags
        $preset = $this->find_preset_for_terms( $product_id, $cat_ids, $tag_ids );
        if ( $preset ) {
            $badge_text = trim( (string) $preset['label'] );
            if ( $badge_text !== '' ) {
                $bg_color   = $preset['bg_color'];
                $text_color = $preset['text_color'];
                $position   = $preset['position'] ? $preset['position'] : $settings['default_position'];
                $case_mode  = $preset['case'] ? $preset['case'] : $settings['default_case'];

                if ( ! array_key_exists( $case_mode, $cases ) ) {
                    $case_mode = $settings['default_case'];
                }

                $hide_sale = $preset['hide_sale'];
                if ( ! in_array( $hide_sale, array( 'default', 'yes', 'no' ), true ) ) {
                    $hide_sale = 'default';
                }

                return array(
                    'text'       => $badge_text,
                    'bg_color'   => $bg_color,
                    'text_color' => $text_color,
                    'position'   => $position,
                    'case'       => $case_mode,
                    'hide_sale'  => $hide_sale,
                );
            }
        }

        // 3) Term meta (category first, then tag)
        if ( $cat_ids ) {
            foreach ( $cat_ids as $term_id ) {
                $cat_text = trim( (string) get_term_meta( $term_id, 'dsi_badge_text', true ) );
                if ( $cat_text !== '' ) {
                    $bg_color   = get_term_meta( $term_id, 'dsi_badge_color', true );
                    $text_color = get_term_meta( $term_id, 'dsi_badge_text_color', true );
                    $position   = get_term_meta( $term_id, 'dsi_badge_position', true );
                    $case_mode  = get_term_meta( $term_id, 'dsi_badge_case', true );

                    if ( ! $position ) {
                        $position = $settings['default_position'];
                    }

                    if ( ! $case_mode ) {
                        $case_mode = $settings['default_case'];
                    }
                    if ( ! array_key_exists( $case_mode, $cases ) ) {
                        $case_mode = $settings['default_case'];
                    }

                    return array(
                        'text'       => $cat_text,
                        'bg_color'   => $bg_color,
                        'text_color' => $text_color,
                        'position'   => $position,
                        'case'       => $case_mode,
                        'hide_sale'  => 'default',
                    );
                }
            }
        }

        if ( $tag_ids ) {
            foreach ( $tag_ids as $term_id ) {
                $tag_text = trim( (string) get_term_meta( $term_id, 'dsi_badge_text', true ) );
                if ( $tag_text !== '' ) {
                    $bg_color   = get_term_meta( $term_id, 'dsi_badge_color', true );
                    $text_color = get_term_meta( $term_id, 'dsi_badge_text_color', true );
                    $position   = get_term_meta( $term_id, 'dsi_badge_position', true );
                    $case_mode  = get_term_meta( $term_id, 'dsi_badge_case', true );

                    if ( ! $position ) {
                        $position = $settings['default_position'];
                    }

                    if ( ! $case_mode ) {
                        $case_mode = $settings['default_case'];
                    }
                    if ( ! array_key_exists( $case_mode, $cases ) ) {
                        $case_mode = $settings['default_case'];
                    }

                    return array(
                        'text'       => $tag_text,
                        'bg_color'   => $bg_color,
                        'text_color' => $text_color,
                        'position'   => $position,
                        'case'       => $case_mode,
                        'hide_sale'  => 'default',
                    );
                }
            }
        }

        return false;
    }

    public function output_product_badge() {
        global $product;
        if ( ! $product instanceof WC_Product ) {
            return;
        }

        $badge = $this->get_badge_for_product( $product->get_id() );
        if ( ! $badge ) {
            return;
        }

        $settings  = $this->get_settings();
        $positions = $this->get_position_options();

        $text       = $badge['text'];
        $bg_color   = $badge['bg_color'];
        $text_color = $badge['text_color'];
        $position   = $badge['position'];
        $case_mode  = $badge['case'];

        if ( ! $position || ! array_key_exists( $position, $positions ) ) {
            $position = $settings['default_position'];
        }

        $text = $this->transform_text_case( $text, $case_mode );

        $styles = array();
        if ( $bg_color ) {
            $styles[] = 'background-color:' . esc_attr( $bg_color );
        }
        if ( $text_color ) {
            $styles[] = 'color:' . esc_attr( $text_color );
        }

        $style_attr = $styles ? ' style="' . esc_attr( implode( ';', $styles ) ) . ';"' : '';

        $pos_class = 'dsi-badge-pos-' . esc_attr( $position );

        echo '<span class="dsi-product-badge woocommerce-badge ' . $pos_class . '"' . $style_attr . '>' . esc_html( $text ) . '</span>';
    }

    public function maybe_hide_sale_flash( $html, $post, $product ) {
        if ( ! $product instanceof WC_Product ) {
            return $html;
        }

        $badge = $this->get_badge_for_product( $product->get_id() );
        if ( ! $badge ) {
            return $html;
        }

        $settings = $this->get_settings();
        $hide_sale = $badge['hide_sale'];

        if ( $hide_sale === 'default' ) {
            $hide_sale = $settings['hide_sale_with_badge'];
        }

        if ( $hide_sale === 'yes' ) {
            return '';
        }

        return $html;
    }

    /* -------------------------------------------------------------------------
     * Styles
     * ---------------------------------------------------------------------- */

    public function inline_styles() {
        ?>
        <style type="text/css">
            .dsi-product-badge {
                position: absolute;
                z-index: 9;
                display: inline-block;
                padding: 0.35em 0.7em;
                font-size: 0.75em;
                font-weight: 600;
                letter-spacing: 0.05em;
                border-radius: 3px;
            }

            .dsi-badge-pos-top-left {
                top: 10px;
                left: 10px;
                right: auto;
                bottom: auto;
            }

            .dsi-badge-pos-top-right {
                top: 10px;
                right: 10px;
                left: auto;
                bottom: auto;
            }

            .dsi-badge-pos-bottom-left {
                bottom: 10px;
                left: 10px;
                top: auto;
                right: auto;
            }

            .dsi-badge-pos-bottom-right {
                bottom: 10px;
                right: 10px;
                top: auto;
                left: auto;
            }

            .woocommerce ul.products li.product,
            .woocommerce-page ul.products li.product {
                position: relative;
            }

            .single-product .product {
                position: relative;
            }

            .dsi-color-field {
                max-width: 120px;
            }

            .dsi-case-buttons .button {
                margin-right: 4px;
                margin-bottom: 2px;
            }
        </style>
        <?php
    }
}

new DSI_Custom_Product_Badges();
