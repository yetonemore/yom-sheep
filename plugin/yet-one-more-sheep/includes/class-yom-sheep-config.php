<?php
namespace YomSheep;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Configuration / Mapper Class - Visual Excel-Style Interface
 */
class Config {

    protected static $instance = null;

    public static function instance() {
        if ( is_null( self::$instance ) ) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {
        add_action( 'admin_post_yom_sheep_save_map', [ $this, 'handle_save_map' ] );
    }

    /**
     * Render the Visual Configuration Page
     */
    public function render_page( $post_id ) {
        if ( ! $post_id ) {
            echo '<div class="notice notice-error"><p>' . esc_html__( 'No Dataset ID provided.', 'yet-one-more-sheep' ) . '</p></div>';
            return;
        }

        // 1. Load Headers (array or JSON text — never json_decode an array).
        $headers = self::decode_meta_array( get_post_meta( $post_id, '_yom_sheep_headers', true ) );

        // 2. Load Data (Universal Reader - Prioritizes Native Array)
        $data_raw = get_post_meta( $post_id, '_yom_sheep_data', true );
        
        $data = [];
        if ( is_array( $data_raw ) ) {
            // PRIMARY: Native array (WP auto-unserializes)
            $data = $data_raw;
        } elseif ( is_string( $data_raw ) && ! empty( $data_raw ) ) {
            // LEGACY FALLBACK 1: Try JSON decode
            $json_attempt = json_decode( $data_raw, true );
            if ( json_last_error() === JSON_ERROR_NONE && is_array( $json_attempt ) ) {
                $data = $json_attempt;
            } else {
                // LEGACY FALLBACK 2: Try stripslashes + JSON
                $json_attempt_2 = json_decode( stripslashes( $data_raw ), true );
                if ( json_last_error() === JSON_ERROR_NONE && is_array( $json_attempt_2 ) ) {
                    $data = $json_attempt_2;
                } else {
                    // LEGACY FALLBACK 3: Try unserialize
                    $unserialized = maybe_unserialize( $data_raw );
                    if ( is_array( $unserialized ) ) {
                        $data = $unserialized;
                    }
                }
            }
        }
        
        // Ensure $data is always an array
        if ( ! is_array( $data ) ) $data = [];

        // Check for valid data
        if ( empty($headers) || empty($data) ) {
            $header_debug = ! empty( $headers )
                ? sprintf(
                    /* translators: %d: column count */
                    __( '%d columns', 'yet-one-more-sheep' ),
                    count( $headers )
                )
                : __( 'Missing', 'yet-one-more-sheep' );
            $data_debug = ! empty( $data )
                ? sprintf(
                    /* translators: %d: row count */
                    __( '%d rows', 'yet-one-more-sheep' ),
                    count( $data )
                )
                : __( 'Missing', 'yet-one-more-sheep' );
            $length_debug = is_string( $data_raw )
                ? sprintf(
                    /* translators: %d: byte length of the stored dataset */
                    __( '%d bytes', 'yet-one-more-sheep' ),
                    strlen( $data_raw )
                )
                : __( 'N/A', 'yet-one-more-sheep' );
            ?>
                <h1><?php echo esc_html__( 'Configuration Error', 'yet-one-more-sheep' ); ?></h1>
                <div class="notice notice-error" style="padding: 20px;">
                    <h3 style="margin-top:0;"><?php echo esc_html__( 'No valid data found', 'yet-one-more-sheep' ); ?></h3>
                    <p><?php
                    echo esc_html(
                        sprintf(
                            /* translators: %d: dataset post ID */
                            __( 'The dataset (ID: %d) appears to be empty or corrupted.', 'yet-one-more-sheep' ),
                            (int) $post_id
                        )
                    );
                    ?></p>
                    <p><strong><?php echo esc_html__( 'Debug info:', 'yet-one-more-sheep' ); ?></strong></p>
                    <ul>
                        <li><?php echo esc_html( sprintf( /* translators: %s: column count or Missing */ __( 'Headers: %s', 'yet-one-more-sheep' ), $header_debug ) ); ?></li>
                        <li><?php echo esc_html( sprintf( /* translators: %s: row count or Missing */ __( 'Data: %s', 'yet-one-more-sheep' ), $data_debug ) ); ?></li>
                        <li><?php echo esc_html( sprintf( /* translators: %s: PHP type of the stored rows */ __( 'Raw data type: %s', 'yet-one-more-sheep' ), gettype( $data_raw ) ) ); ?></li>
                        <li><?php echo esc_html( sprintf( /* translators: %s: byte length or N/A */ __( 'Raw length: %s', 'yet-one-more-sheep' ), $length_debug ) ); ?></li>
                        <li><?php
                        echo esc_html(
                            sprintf(
                                /* translators: 1: JSON error message, 2: JSON error code */
                                __( 'JSON error: %1$s (Code: %2$s)', 'yet-one-more-sheep' ),
                                json_last_error_msg(),
                                (string) json_last_error()
                            )
                        );
                        ?></li>
                    </ul>
                    <p style="margin-top:15px;">
                        <a href="<?php echo esc_url( admin_url( 'admin.php?page=yom-sheep&tab=import' ) ); ?>" class="button button-primary button-hero"><?php echo esc_html__( 'Re-import sheet', 'yet-one-more-sheep' ); ?></a>
                    </p>
                </div>
            <?php
            return;
        }

        $preview_rows = array_slice( $data, 0, 5 );

        $settings_raw = get_post_meta( $post_id, '_yom_sheep_settings', true );
        if ( is_string( $settings_raw ) && $settings_raw !== '' ) {
            $decoded = json_decode( $settings_raw, true );
            $settings_raw = is_array( $decoded ) ? $decoded : array();
        }
        $settings = \YomSheep\Security\Schema::sanitize_settings( is_array( $settings_raw ) ? $settings_raw : array() );

        $map = self::decode_meta_array( get_post_meta( $post_id, '_yom_sheep_map', true ) );

        $post = get_post( $post_id );
        ?>

        <div class="yom-sheep-admin-config-wrapper">
            <div style="display:flex; justify-content:space-between; align-items:center;">
                <h1 class="wp-heading-inline" style="margin:0;"><?php
                echo esc_html(
                    sprintf(
                        /* translators: %s: dataset title */
                        __( 'Configure: %s', 'yet-one-more-sheep' ),
                        $post->post_title
                    )
                );
                ?></h1>
                <a href="<?php echo esc_url( admin_url( 'admin.php?page=yom-sheep&tab=import' ) ); ?>" class="button"><?php echo esc_html__( 'Re-import / replace data', 'yet-one-more-sheep' ); ?></a>
            </div>
            <hr class="wp-header-end">
            
            <form action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post">
                <input type="hidden" name="action" value="yom_sheep_save_map">
                <input type="hidden" name="yom_sheep_post_id" value="<?php echo esc_attr( $post_id ); ?>">
                <?php wp_nonce_field( 'yom_sheep_map_nonce', 'yom_sheep_nonce' ); ?>

                <!-- Global Settings -->
                <div class="card" style="padding: 15px 20px; margin-bottom: 20px;">
                    <h2 style="margin-top:0;"><?php echo esc_html__( 'Display Settings', 'yet-one-more-sheep' ); ?></h2>
                    <div class="ys-admin-settings-row">
                        <label>
                            <strong><?php echo esc_html__( 'Default Layout:', 'yet-one-more-sheep' ); ?></strong>
                            <select name="settings[layout]" id="ys-admin-layout-select">
                                <option value="grid" <?php selected( $settings['layout'], 'grid' ); ?>><?php echo esc_html__( 'Card Grid (Visual)', 'yet-one-more-sheep' ); ?></option>
                                <option value="table" <?php selected( $settings['layout'], 'table' ); ?>><?php echo esc_html__( 'Sortable Table (Data)', 'yet-one-more-sheep' ); ?></option>
                            </select>
                        </label>
                        <label>
                            <strong><?php echo esc_html__( 'Items per page', 'yet-one-more-sheep' ); ?></strong>
                            <input type="number" name="settings[per_page]" value="<?php echo esc_attr( $settings['per_page'] ); ?>" min="5" max="200" style="width:80px;">
                        </label>
                        <label>
                            <input type="checkbox" name="settings[full_bleed]" value="1" <?php checked( ! empty( $settings['full_bleed'] ) ); ?>>
                            <?php echo esc_html__( 'Full bleed', 'yet-one-more-sheep' ); ?>
                        </label>
                    </div>
                </div>

                <?php
                    $quote_raw = get_post_meta( $post_id, '_yom_sheep_quote_settings', true );
                    if ( is_string( $quote_raw ) && $quote_raw !== '' ) {
                        $decoded_quote = json_decode( $quote_raw, true );
                        $quote_raw     = is_array( $decoded_quote ) ? $decoded_quote : array();
                    }
                    $quote_settings = \YomSheep\Security\Schema::sanitize_quote_settings( is_array( $quote_raw ) ? $quote_raw : array() );
                    $provider       = $quote_settings['provider'];
                ?>
                <div class="card ys-admin-quote-card">
                    <h2 style="margin-top:0;"><?php echo esc_html__( 'Quote request', 'yet-one-more-sheep' ); ?></h2>
                    <div class="ys-admin-settings-row">
                        <label>
                            <input type="checkbox" name="quote_settings[enable]" value="1" <?php checked( $quote_settings['enable'], '1' ); ?>>
                            <strong><?php echo esc_html__( 'Enable quote requests', 'yet-one-more-sheep' ); ?></strong>
                        </label>
                    </div>
                    <div class="ys-admin-settings-row" id="ys-admin-quote-extended-settings" style="display: <?php echo '1' === $quote_settings['enable'] ? 'flex' : 'none'; ?>; gap: 15px; flex-wrap: wrap;">
                        <label>
                            <strong><?php echo esc_html__( 'Provider', 'yet-one-more-sheep' ); ?></strong>
                            <select name="quote_settings[provider]" id="yom-sheep-quote-provider">
                                <option value="native" <?php selected( $provider, 'native' ); ?>><?php echo esc_html__( 'Native email form', 'yet-one-more-sheep' ); ?></option>
                                <option value="cf7" <?php selected( $provider, 'cf7' ); ?>><?php echo esc_html__( 'Contact Form 7', 'yet-one-more-sheep' ); ?></option>
                                <option value="gf" <?php selected( $provider, 'gf' ); ?>><?php echo esc_html__( 'Gravity Forms', 'yet-one-more-sheep' ); ?></option>
                            </select>
                        </label>
                        <input type="hidden" name="quote_settings[display_mode]" value="<?php echo esc_attr( $quote_settings['display_mode'] ); ?>">
                        <label>
                            <strong><?php echo esc_html__( 'Recipient email', 'yet-one-more-sheep' ); ?></strong>
                            <input type="email" name="quote_settings[recipient_email]" value="<?php echo esc_attr( $quote_settings['recipient_email'] ); ?>" placeholder="<?php echo esc_attr__( 'Site admin email', 'yet-one-more-sheep' ); ?>">
                        </label>
                        <label>
                            <strong><?php echo esc_html__( 'Email subject', 'yet-one-more-sheep' ); ?></strong>
                            <input type="text" name="quote_settings[email_subject]" value="<?php echo esc_attr( $quote_settings['email_subject'] ); ?>" maxlength="200">
                        </label>
                        <label>
                            <strong><?php echo esc_html__( 'Quote page', 'yet-one-more-sheep' ); ?></strong>
                            <?php
                            wp_dropdown_pages(
                                array(
                                    'name'              => 'quote_settings[quote_page_id]',
                                    'selected'          => (int) $quote_settings['quote_page_id'],
                                    'show_option_none'  => esc_html__( 'Catalog modal only', 'yet-one-more-sheep' ),
                                    'option_none_value' => '0',
                                )
                            );
                            ?>
                        </label>
                        <label>
                            <strong><?php echo esc_html__( 'Target field class', 'yet-one-more-sheep' ); ?></strong>
                            <input type="text" name="quote_settings[target_class]" value="<?php echo esc_attr( $quote_settings['target_class'] ); ?>">
                        </label>
                        <label>
                            <strong><?php echo esc_html__( 'Max items', 'yet-one-more-sheep' ); ?></strong>
                            <input type="number" name="quote_settings[max_items]" min="1" max="100" value="<?php echo esc_attr( (string) $quote_settings['max_items'] ); ?>">
                        </label>
                    </div>
                    <p class="description" data-provider-help="native"><?php echo esc_html__( 'Native quotes open on the catalog and email the recipient through WordPress. Leave the recipient empty to use the site admin email. The server rebuilds every line from the published dataset.', 'yet-one-more-sheep' ); ?></p>
                    <p class="description" data-provider-help="cf7" hidden><?php echo esc_html__( 'Contact Form 7: add a field named yom-sheep-payload, or give the field the target class. Put the form on the quote page. Legacy field name nyu-sfs-payload still works.', 'yet-one-more-sheep' ); ?></p>
                    <p class="description" data-provider-help="gf" hidden><?php echo esc_html__( 'Gravity Forms: set the field input name to yom_sheep_quote_payload, or add the target class. Put the form on the quote page. Legacy name nyu_sfs_quote_payload still works.', 'yet-one-more-sheep' ); ?></p>
                </div>

                <!-- Visual Mapper -->
                <div class="card" style="padding: 15px 20px;">
                    <h2 style="margin-top:0;"><?php echo esc_html__( 'Column Configuration', 'yet-one-more-sheep' ); ?></h2>
                    <p class="description"><?php echo esc_html__( 'Configure how each column appears. Scroll horizontally to see all columns.', 'yet-one-more-sheep' ); ?></p>
                    
                    <div class="ys-admin-mapper-wrapper">
                        <table class="ys-admin-mapper-table">
                            <thead>
                                <tr>
                                    <?php $col_index = 0; $facet_slots = 0; foreach ( $headers as $header ) : 
                                        $h_key = $header;
                                        // Opaque numeric form identity: header text must never be embedded in
                                        // PHP form field names (brackets/Unicode/reserved words are data, not
                                        // transport structure). Server maps N back to the stored header list (R2-B2).
                                        $fid = (int) $col_index;
                                        $saved = isset($map[$h_key]) ? $map[$h_key] : [];
                                        $visible = isset($saved['visible']) ? $saved['visible'] : '1';
                                        $include_in_quote = isset($saved['include_in_quote']) ? $saved['include_in_quote'] : ($col_index < 3 ? '1' : '0');
                                        $label = isset($saved['label']) ? $saved['label'] : $header;
                                        $type = isset($saved['type']) ? $saved['type'] : $this->auto_detect_type($header, $preview_rows, $h_key);
                                        $role = isset($saved['role']) ? $saved['role'] : $this->auto_suggest_role($header);
                                        if ( isset( $saved['is_filter'] ) ) {
                                            $is_filter = $saved['is_filter'];
                                        } else {
                                            $is_filter = $this->default_filter_flag( $header, $role, $facet_slots );
                                        }
                                    ?>
                                    <th>
                                            <!-- Always Show All Controls -->
                                            
                                            <!-- Label Input -->
                                            <div class="ys-admin-control-group">
                                                <label><?php echo esc_html__( 'Label:', 'yet-one-more-sheep' ); ?></label>
                                                <input type="text" name="map[<?php echo esc_attr( (string) $fid ); ?>][label]" value="<?php echo esc_attr($label); ?>" style="width:100%;">
                                            </div>

                                            <!-- Type Dropdown -->
                                            <div class="ys-admin-control-group">
                                                <label><?php echo esc_html__( 'Type:', 'yet-one-more-sheep' ); ?></label>
                                                <select name="map[<?php echo esc_attr( (string) $fid ); ?>][type]" style="width:100%;">
                                                    <option value="text" <?php selected($type, 'text'); ?>><?php echo esc_html__( 'Text', 'yet-one-more-sheep' ); ?></option>
                                                    <option value="number" <?php selected($type, 'number'); ?>><?php echo esc_html__( 'Number', 'yet-one-more-sheep' ); ?></option>
                                                    <option value="url" <?php selected($type, 'url'); ?>><?php echo esc_html__( 'URL/Image', 'yet-one-more-sheep' ); ?></option>
                                                </select>
                                            </div>

                                            <!-- Role Dropdown -->
                                            <div class="ys-admin-control-group ys-admin-role-group">
                                                <label><?php echo esc_html__( 'Role:', 'yet-one-more-sheep' ); ?></label>
                                                <select name="map[<?php echo esc_attr( (string) $fid ); ?>][role]" style="width:100%;">
                                                    <option value="detail" <?php selected($role, 'detail'); ?>><?php echo esc_html__( 'Card Detail / Table Col', 'yet-one-more-sheep' ); ?></option>
                                                    <option value="title" <?php selected($role, 'title'); ?>><?php echo esc_html__( 'Card Title / Primary', 'yet-one-more-sheep' ); ?></option>
                                                    <option value="image" <?php selected($role, 'image'); ?>><?php echo esc_html__( 'Image Source', 'yet-one-more-sheep' ); ?></option>
                                                    <option value="facet" <?php selected($role, 'facet'); ?>><?php echo esc_html__( 'Filter / Facet', 'yet-one-more-sheep' ); ?></option>
                                                    <option value="search" <?php selected($role, 'search'); ?>><?php echo esc_html__( 'Search Only', 'yet-one-more-sheep' ); ?></option>
                                                    <option value="ignore" <?php selected($role, 'ignore'); ?>><?php echo esc_html__( 'Hidden', 'yet-one-more-sheep' ); ?></option>
                                                </select>
                                            </div>
                                            <!-- Sidebar Filter Checkbox -->
                                            <div class="ys-admin-control-group" style="margin-top:8px; padding-top:8px; border-top:1px dashed #eee;">
                                                <label style="color:#0073aa; font-weight:500;">
                                                    <input type="checkbox" name="map[<?php echo esc_attr( (string) $fid ); ?>][is_filter]" value="1" <?php checked($is_filter, '1'); ?>>
                                                    <?php echo esc_html__( 'Add to Sidebar Filters', 'yet-one-more-sheep' ); ?>
                                                </label>
                                            </div>

                                            <!-- Visibility -->
                                            <div class="ys-admin-control-group" style="margin-top:5px;">
                                                <label>
                                                    <input type="checkbox" name="map[<?php echo esc_attr( (string) $fid ); ?>][visible]" value="1" <?php checked($visible, '1'); ?>>
                                                    <?php echo esc_html__( 'Show in Output', 'yet-one-more-sheep' ); ?>
                                                </label>
                                            </div>

                                            <!-- Include in Quote (Phase 12) -->
                                            <div class="ys-admin-control-group" style="margin-top:5px; background: #f0f6fc; padding: 4px; border: 1px solid #c8e1ff;">
                                                <label style="color: #0366d6; font-weight: 500;">
                                                    <input type="checkbox" name="map[<?php echo esc_attr( (string) $fid ); ?>][include_in_quote]" value="1" <?php checked($include_in_quote, '1'); ?>>
                                                    <?php echo esc_html__( 'Include in Quote', 'yet-one-more-sheep' ); ?>
                                                </label>
                                            </div>
                                    </th>
                                    <?php $col_index++; endforeach; ?>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ( $preview_rows as $row ) : ?>
                                <tr>
                                    <?php foreach ( $headers as $header ) : ?>
                                        <td title="<?php echo esc_attr($row[$header] ?? ''); ?>">
                                            <?php
                                            $preview_cell = (string) ( $row[ $header ] ?? '' );
                                            $preview_cell = function_exists( 'mb_substr' ) ? mb_substr( $preview_cell, 0, 40 ) : substr( $preview_cell, 0, 40 );
                                            echo esc_html( $preview_cell );
                                            ?>
                                        </td>
                                    <?php endforeach; ?>
                                </tr>
                                <?php endforeach; ?>
                                <?php if ( count($data) > 5 ) : ?>
                                <tr>
                                    <?php foreach ( $headers as $header ) : ?>
                                        <td style="text-align:center; color:#999;"><?php
                                        echo esc_html(
                                            sprintf(
                                                /* translators: %d: number of rows hidden from the preview */
                                                __( '... %d more rows', 'yet-one-more-sheep' ),
                                                count( $data ) - 5
                                            )
                                        );
                                        ?></td>
                                    <?php endforeach; ?>
                                </tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>

                <p class="submit" style="margin-top:20px;">
                    <input type="submit" class="button button-primary button-hero" value="<?php echo esc_attr__( 'Save configuration', 'yet-one-more-sheep' ); ?>">
                    <a href="<?php echo esc_url( admin_url( 'admin.php?page=yom-sheep' ) ); ?>" class="button button-secondary" style="margin-left:10px;"><?php echo esc_html__( 'Cancel', 'yet-one-more-sheep' ); ?></a>
                </p>
            </form>
        </div>
        <?php
    }

    /**
     * Read map or header meta that may already be an array or JSON text.
     *
     * Legacy installs stored a PHP array. Passing that array to json_decode()
     * is a TypeError on PHP 8.1+.
     *
     * @param mixed $raw Post meta value.
     * @return array
     */
    public static function decode_meta_array( $raw ) {
        if ( is_array( $raw ) ) {
            return $raw;
        }
        if ( ! is_string( $raw ) || $raw === '' ) {
            return array();
        }
        $decoded = json_decode( $raw, true );
        if ( is_array( $decoded ) ) {
            return $decoded;
        }
        $decoded = json_decode( stripslashes( $raw ), true );
        if ( is_array( $decoded ) ) {
            return $decoded;
        }
        if ( function_exists( 'maybe_unserialize' ) ) {
            $unserialized = maybe_unserialize( $raw );
            if ( is_array( $unserialized ) ) {
                return $unserialized;
            }
        }
        return array();
    }

    /**
     * Auto-detect data type based on sample values
     */
    private function auto_detect_type( $header, $rows, $key ) {
        $lower = strtolower($header);
        if ( strpos($lower, 'image') !== false || strpos($lower, 'photo') !== false || strpos($lower, 'url') !== false ) {
            return 'url';
        }
        
        // Check first few values
        $numeric_count = 0;
        foreach ( array_slice($rows, 0, 3) as $row ) {
            $val = isset($row[$key]) ? $row[$key] : '';
            if ( is_numeric($val) ) $numeric_count++;
        }
        if ( $numeric_count >= 2 ) return 'number';
        
        return 'text';
    }

    /**
     * Auto-suggest role based on header name
     */
    private function auto_suggest_role( $header ) {
        $lower = strtolower($header);
        if ( strpos($lower, 'image') !== false || strpos($lower, 'photo') !== false || strpos($lower, 'thumb') !== false ) {
            return 'image';
        }
        if ( strpos($lower, 'title') !== false || strpos($lower, 'name') !== false || strpos($lower, 'model') !== false ) {
            return 'title';
        }
        if ( strpos($lower, 'category') !== false || strpos($lower, 'type') !== false || strpos($lower, 'brand') !== false || strpos($lower, 'status') !== false ) {
            return 'facet';
        }
        return 'detail';
    }

    /**
     * First four categorical columns start as filters. Title, image, and price do not.
     *
     * @param string $header Header text.
     * @param string $role   Suggested or saved role.
     * @param int    $slots  Filters already assigned.
     * @return string
     */
    private function default_filter_flag( $header, $role, &$slots ) {
        $lower = strtolower( (string) $header );
        $blocked_role = in_array( $role, array( 'title', 'image' ), true );
        $blocked_name = 1 === preg_match( '/price|cost|amount|image|photo|thumb|url|sku|description|notes?/', $lower );
        if ( $blocked_role || $blocked_name || $slots >= 4 ) {
            return '0';
        }
        $slots++;
        return '1';
    }

    /**
     * Handle Save
     */
    public function handle_save_map() {
        if ( ! isset( $_POST['yom_sheep_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['yom_sheep_nonce'] ) ), 'yom_sheep_map_nonce' ) ) {
            wp_die( esc_html__( 'Security check failed.', 'yet-one-more-sheep' ), '', array( 'response' => 403 ) );
        }

        \YomSheep\Security\Schema::require_manage_cap();

        $post_id = isset( $_POST['yom_sheep_post_id'] ) ? absint( wp_unslash( $_POST['yom_sheep_post_id'] ) ) : 0;
        \YomSheep\Security\Schema::require_dataset_post( $post_id );

        $map = isset( $_POST['map'] ) ? map_deep( wp_unslash( $_POST['map'] ), 'sanitize_text_field' ) : array();
        $headers = array();
        foreach ( self::decode_meta_array( get_post_meta( $post_id, '_yom_sheep_headers', true ) ) as $header ) {
            if ( is_scalar( $header ) ) {
                $headers[] = (string) $header;
            }
        }
        if ( empty( $headers ) ) {
            wp_die(
                esc_html__( 'This dataset has no importable columns to map. Please re-import the sheet.', 'yet-one-more-sheep' ),
                esc_html__( 'Save failed', 'yet-one-more-sheep' ),
                array( 'response' => 400 )
            );
        }

        // Form keys are opaque numeric identities; header text is resolved from
        // the authoritative stored list, never parsed out of field names (R2-B2).
        $clean_map = \YomSheep\Security\Schema::sanitize_indexed_map( $map, $headers );

        // Semantic completeness: every dataset column must be mapped. A valid-JSON
        // but incomplete map would silently blank columns in the public catalog.
        $missing = array_values( array_diff( $headers, array_keys( $clean_map ) ) );
        if ( ! empty( $missing ) ) {
            wp_die(
                esc_html(
                    sprintf(
                        /* translators: %d: number of columns missing from the mapper submission */
                        __( 'Mapper submission is incomplete (%d column(s) missing). Please reload the mapper and save again.', 'yet-one-more-sheep' ),
                        count( $missing )
                    )
                ),
                esc_html__( 'Save failed', 'yet-one-more-sheep' ),
                array( 'response' => 400 )
            );
        }

        // Canonical storage order: authoritative header order, independent of
        // the order the form happened to submit.
        $ordered_map = array();
        foreach ( $headers as $header_text ) {
            $ordered_map[ $header_text ] = $clean_map[ $header_text ];
        }
        $clean_map = $ordered_map;

        $settings = isset( $_POST['settings'] ) ? map_deep( wp_unslash( $_POST['settings'] ), 'sanitize_text_field' ) : array();
        $clean_settings = \YomSheep\Security\Schema::sanitize_settings( $settings );

        $quote_settings = isset( $_POST['quote_settings'] ) ? map_deep( wp_unslash( $_POST['quote_settings'] ), 'sanitize_text_field' ) : array();
        if ( ! is_array( $quote_settings ) ) {
            $quote_settings = array();
        }
        // Checkbox: present means enabled.
        if ( isset( $quote_settings['enable'] ) ) {
            $quote_settings['enable'] = '1';
        } else {
            $quote_settings['enable'] = '0';
        }
        $clean_quote_settings = \YomSheep\Security\Schema::sanitize_quote_settings( $quote_settings );

        // Pre-encoded JSON must be wp_slash()ed: update_post_meta() unslashes on write (CLD-N1).
        update_post_meta( $post_id, '_yom_sheep_map', \YomSheep\Security\Schema::json_for_post_meta( $clean_map, JSON_UNESCAPED_UNICODE ) );
        update_post_meta( $post_id, '_yom_sheep_settings', \YomSheep\Security\Schema::json_for_post_meta( $clean_settings ) );
        update_post_meta( $post_id, '_yom_sheep_quote_settings', \YomSheep\Security\Schema::json_for_post_meta( $clean_quote_settings ) );

        // Fail loud unless the stored map round-trips exactly: JSON validity alone
        // does not catch incomplete-but-valid maps or slashing corruption (R2-B2/CLD-N1).
        $map_stored = get_post_meta( $post_id, '_yom_sheep_map', true );
        $map_check  = self::decode_meta_array( $map_stored );
        if ( ! is_array( $map_check ) || array_map( 'strval', array_keys( $map_check ) ) !== $headers || $map_check !== $clean_map ) {
            wp_die(
                esc_html__( 'Failed to persist the column map exactly as submitted. Please retry or contact support.', 'yet-one-more-sheep' ),
                esc_html__( 'Save failed', 'yet-one-more-sheep' ),
                array( 'response' => 500 )
            );
        }

        $tab = isset( $_POST['yom_sheep_tab'] ) ? sanitize_text_field( wp_unslash( $_POST['yom_sheep_tab'] ) ) : 'mapping';
        wp_safe_redirect( admin_url( 'admin.php?page=yom-sheep&action=config&post_id=' . $post_id . '&tab=' . rawurlencode( $tab ) ) );
        exit;
    }
}
