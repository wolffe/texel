<?php
/**
 * Plugin Name: Texel - Simple Post Editor
 * Plugin URI: https://getbutterfly.com/wordpress-plugins/texel-post-page-editor/
 * Description: Edit all public post types from a single settings page with textarea support.
 * Version: 1.0.0
 * Author: Ciprian Popescu
 * Author URI: https://getbutterfly.com/
 * License: GPL v3 or later
 * License URI: https://www.gnu.org/licenses/gpl-3.0.html
 * Requires at least: 4.9
 * Requires PHP: 8.0
 *
 * Texel - Simple Post Editor
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with this program. If not, see <http://www.gnu.org/licenses/>.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

define( 'TEXEL_VERSION', '1.0.0' );

add_action(
    'admin_menu',
    function () {
        add_menu_page(
            __( 'Texel - Simple Post Editor', 'texel' ),
            __( 'Texel - Simple Post Editor', 'texel' ),
            'manage_options',
            'texel',
            'texel_render_admin_page',
            'dashicons-edit',
            80
        );
    }
);

/**
 * Setup WordPress CodeMirror for content editing
 */
function texel_setup_codemirror() {
    // WordPress CodeMirror setup with linting disabled to suppress indentation warnings
    wp_enqueue_code_editor(
        [
            'type'       => 'text/html',
            'codemirror' => [
                'lineNumbers' => true,
                'mode'        => 'htmlmixed',
                'lint'        => false, // Disable linting to suppress indentation warnings
            ],
        ]
    );

    // Register Google Fonts
    wp_register_style(
        'texel-google-fonts',
        'https://fonts.googleapis.com/css2?family=Geist+Mono:wght@100..900&family=Inter:ital,opsz,wght@0,14..32,100..900;1,14..32,100..900&display=swap',
        [],
        TEXEL_VERSION
    );

    // Register our custom editor script
    wp_register_script(
        'texel-editor-js',
        plugin_dir_url( __FILE__ ) . 'texel-editor.js',
        [ 'wp-theme-plugin-editor', 'jquery' ],
        TEXEL_VERSION,
        true
    );

    // Localize script with AJAX data
    wp_localize_script(
        'texel-editor-js',
        'texel_ajax',
        [
            'ajaxurl' => admin_url( 'admin-ajax.php' ),
            'nonce'   => wp_create_nonce( 'texel_ajax_nonce' ),
        ]
    );
}
add_action( 'admin_enqueue_scripts', 'texel_setup_codemirror' );

function texel_render_admin_page() {
    // Verify nonce for security
    if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ?? '' ) ), 'texel_admin_nonce' ) && ! current_user_can( 'manage_options' ) ) {
        wp_die( esc_html__( 'Security check failed', 'texel' ) );
    }

    $action  = sanitize_text_field( wp_unslash( $_GET['action'] ?? 'list' ) );
    $post_id = isset( $_GET['post_id'] ) ? intval( sanitize_text_field( wp_unslash( $_GET['post_id'] ) ) ) : 0;

    if ( $action === 'edit' && $post_id ) {
        texel_render_edit_form( $post_id );
    } else {
        texel_render_list_table();
    }
}

/**
 * List posts with pagination, search, and taxonomy filter
 */
function texel_render_list_table() {
    // Verify nonce for security
    if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ?? '' ) ), 'texel_admin_nonce' ) && ! current_user_can( 'manage_options' ) ) {
        wp_die( esc_html__( 'Security check failed', 'texel' ) );
    }

    $public_post_types = get_post_types( [ 'public' => true ], 'objects' );
    $selected_type     = sanitize_text_field( wp_unslash( $_GET['post_type'] ?? key( $public_post_types ) ) );

    $paged    = max( 1, intval( sanitize_text_field( wp_unslash( $_GET['paged'] ?? 1 ) ) ) );
    $per_page = 20;
    $search   = sanitize_text_field( wp_unslash( $_GET['s'] ?? '' ) );

    // Build query args
    $args = [
        'post_type'      => $selected_type,
        'posts_per_page' => $per_page,
        'paged'          => $paged,
    ];
    if ( $search ) {
        $args['s'] = $search;
    }

    // Taxonomy filter
    $tax_filter = sanitize_text_field( wp_unslash( $_GET['tax_filter'] ?? '' ) );
    $term_id    = intval( sanitize_text_field( wp_unslash( $_GET['term_id'] ?? 0 ) ) );
    if ( $tax_filter && $term_id ) {
        // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- Taxonomy filtering is necessary for user functionality
        $args['tax_query'] = [
            [
                'taxonomy' => $tax_filter,
                'field'    => 'term_id',
                'terms'    => $term_id,
            ],
        ];
    }

    $query = new WP_Query( $args );

    // Enqueue fonts and scripts for the main page
    wp_enqueue_style( 'texel-google-fonts' );
    wp_enqueue_style( 'texel-admin-css', plugin_dir_url( __FILE__ ) . 'texel-admin.css', [ 'texel-google-fonts' ], TEXEL_VERSION );
    wp_enqueue_script( 'texel-editor-js' );

    echo '<div class="wrap">
    <h1>' . esc_html__( 'Texel - Simple Post Editor', 'texel' ) . '</h1>

        <div class="texel-loading-overlay" id="texel-loading-overlay">
            <div>
                <div class="texel-loading-spinner"></div>
                <div class="texel-loading-text">' . esc_html__( 'Loading...', 'texel' ) . '</div>
            </div>
        </div>

        <div class="tablenav top">
            <form method="get">
                <input type="hidden" name="page" value="texel">

                <label>' . esc_html__( 'Post type:', 'texel' ) . ' 
                <select id="texel-post-type-selector" name="post_type" onchange="texelShowLoading(this)">';

    foreach ( $public_post_types as $type => $obj ) {
        $sel = ( $selected_type === $type ) ? 'selected' : '';
        echo '<option value="' . esc_attr( $type ) . '" ' . esc_attr( $sel ) . '>' . esc_html( $obj->labels->name ) . '</option>';
    }

                echo '</select>
            </label> ';

            // Taxonomy filter
            $taxonomies = get_object_taxonomies( $selected_type, 'objects' );
    if ( $taxonomies ) {
        echo '<label>' . esc_html__( 'Filter:', 'texel' ) . ' ';
        echo '<select id="texel-tax-filter-selector" name="tax_filter" onchange="texelShowLoading(this)">';
        echo '<option value="">' . esc_html__( 'All taxonomies', 'texel' ) . '</option>';
        foreach ( $taxonomies as $tax ) {
            $sel = ( $tax_filter === $tax->name ) ? 'selected' : '';
            echo '<option value="' . esc_attr( $tax->name ) . '" ' . esc_attr( $sel ) . '>' . esc_html( $tax->labels->name ) . '</option>';
        }
        echo '</select></label> ';

        if ( $tax_filter ) {
            wp_dropdown_categories(
                [
                    'taxonomy'        => $tax_filter,
                    'name'            => 'term_id',
                    'selected'        => $term_id,
                    'show_option_all' => __( 'All terms', 'texel' ),
                    'hide_empty'      => false,
                    'value_field'     => 'term_id',
                    'id'              => 'texel-term-selector',
                ]
            );
        }
    }

    // Search box
    echo ' <input type="search" name="s" value="' . esc_attr( $search ) . '" placeholder="' . esc_attr__( 'Search...', 'texel' ) . '">';
    echo ' <input type="submit" class="button" value="' . esc_attr__( 'Filter', 'texel' ) . '">';
    echo '</form>
    </div>';

    echo '<table class="widefat striped">';
    echo '<thead><tr><th>' . esc_html__( 'Image', 'texel' ) . '</th><th>ID</th><th>Title</th><th>Author</th><th>Date</th><th>Actions</th></tr></thead><tbody>';

    foreach ( $query->posts as $post ) {
        $edit_url      = wp_nonce_url( admin_url( 'admin.php?page=texel&action=edit&post_id=' . esc_attr( $post->ID ) . '&post_type=' . esc_attr( $selected_type ) ), 'texel_admin_nonce' );
        $view_url      = get_permalink( $post );
        $thumbnail_id  = get_post_thumbnail_id( $post->ID );
        $thumbnail_url = $thumbnail_id ? wp_get_attachment_image_url( $thumbnail_id, [ 48, 48 ] ) : '';
        $thumbnail_alt = $thumbnail_id ? get_post_meta( $thumbnail_id, '_wp_attachment_image_alt', true ) : '';

        echo '<tr>';
        echo '<td class="texel-featured-image-cell">';
        if ( $thumbnail_url ) {
            echo '<img src="' . esc_url( $thumbnail_url ) . '" alt="' . esc_attr( $thumbnail_alt ) . '" class="texel-table-featured-image" width="48" height="48" />';
        } else {
            echo '<div class="texel-no-image">' . esc_html__( 'No Image', 'texel' ) . '</div>';
        }
        echo '</td>';
        echo '<td>' . esc_html( $post->ID ) . '</td>';
        echo '<td>' . esc_html( $post->post_title ) . '</td>';
        $author_name  = get_the_author_meta( 'display_name', $post->post_author );
        $author_data  = get_userdata( $post->post_author );
        $author_roles = $author_data ? $author_data->roles : [];
        $author_role  = ( ! empty( $author_roles ) && is_array( $author_roles ) ) ? ucfirst( $author_roles[0] ) : 'No Role';
        echo '<td>' . esc_html( $author_name ) . '<br><small>(' . esc_html( $author_role ) . ' - ID: ' . esc_html( $post->post_author ) . ')</small></td>';
        echo '<td>' . esc_html( $post->post_date ) . '</td>';
        echo '<td><a href="' . esc_url( $edit_url ) . '">' . esc_html__( 'Edit', 'texel' ) . '</a> | <a href="' . esc_url( $view_url ) . '" target="_blank">' . esc_html__( 'View', 'texel' ) . '</a></td>';
        echo '</tr>';
    }

    echo '</tbody></table>';

    // Pagination
    $total_pages = $query->max_num_pages;
    if ( $total_pages > 1 ) {
        $base_url = remove_query_arg( 'paged' );
        echo '<div class="tablenav"><div class="tablenav-pages">';
        echo wp_kses_post(
            paginate_links(
                [
                    'base'      => add_query_arg( 'paged', '%#%', $base_url ),
                    'format'    => '',
                    'prev_text' => esc_html__( '&laquo;', 'texel' ),
                    'next_text' => esc_html__( '&raquo;', 'texel' ),
                    'total'     => $total_pages,
                    'current'   => $paged,
                ]
            )
        );
        echo '</div></div>';
    }

    echo '</div>';
}

/**
 * Render edit form for a single post
 */
function texel_render_edit_form( int $post_id ) {
    $post = get_post( $post_id );
    if ( ! $post ) {
        echo '<div class="error"><p>' . esc_html__( 'Invalid post.', 'texel' ) . '</p></div>';
        return;
    }

    if ( isset( $_POST['texel_nonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['texel_nonce'] ) ), 'texel_save_' . $post_id ) ) {
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Data is sanitized in texel_save_post function
        texel_save_post( $post_id, wp_unslash( $_POST['texel'] ?? [] ) );
        $post = get_post( $post_id ); // reload
        echo '<div class="updated"><p>' . esc_html__( 'Post updated.', 'texel' ) . '</p></div>';
    }

    // Enqueue scripts and styles for the editor
    wp_enqueue_style( 'texel-google-fonts' );
    wp_enqueue_style( 'texel-admin-css', plugin_dir_url( __FILE__ ) . 'texel-admin.css', [ 'texel-google-fonts' ], TEXEL_VERSION );

    // Enqueue media scripts for featured image functionality
    wp_enqueue_media();

    wp_enqueue_script( 'texel-editor-js' );

    echo '<div class="wrap">
        <h1>' . sprintf(
            /* translators: %s is the post title */
        esc_html__( 'Edit %s', 'texel' ),
        esc_html( $post->post_title )
    ) . '</h1>';

        // Show notice if post type was just changed
    if ( isset( $_GET['post_type_changed'] ) && $_GET['post_type_changed'] === '1' ) {
        echo '<div class="notice notice-success is-dismissible">';
        echo '<p><strong>' . esc_html__( 'Post Type Updated', 'texel' ) . '</strong></p>';
        echo '<p>' . esc_html__( 'The post type has been successfully changed. Please review the taxonomies and meta fields below.', 'texel' ) . '</p>';
        echo '</div>';
    }

        // Action links
        $view_url = get_permalink( $post->ID );
        $edit_url = get_edit_post_link( $post->ID );
        $main_url = wp_nonce_url( admin_url( 'admin.php?page=texel' ), 'texel_admin_nonce' );

        echo '<div class="texel-action-links">
            <a href="' . esc_url( $main_url ) . '" class="button button-secondary">' . esc_html__( '← Back to Main Page', 'texel' ) . '</a>
            <a href="' . esc_url( $view_url ) . '" target="_blank" class="button button-secondary">' . esc_html__( 'View Post', 'texel' ) . '</a>
            <a href="' . esc_url( $edit_url ) . '" class="button button-secondary">' . esc_html__( 'Edit with Default Editor', 'texel' ) . '</a>
        </div>

        <form method="post">';
            wp_nonce_field( 'texel_save_' . $post_id, 'texel_nonce' );
            echo '<input type="hidden" name="post_id" value="' . esc_attr( $post_id ) . '">

            <div class="texel-edit-container">
                <div>
                <div class="texel-main-content">
                    <h2 class="texel-section-header">' . esc_html__( 'Content', 'texel' ) . '</h2>

                    <div class="texel-section-content">
                        <p>
                            <label for="texel_title">' . esc_html__( 'Title', 'texel' ) . '</label>
                            <br>
                            <input type="text" id="texel_title" name="texel[post_title]" value="' . esc_attr( $post->post_title ) . '" class="large-text hero-text">
                        </p>

                        <p>
                            <label for="texel_content">' . esc_html__( 'Content', 'texel' ) . '</label>
                            <br>
                            <textarea id="texel_content" name="texel[post_content]" rows="10" cols="80" class="large-text">' . esc_textarea( $post->post_content ) . '</textarea>
                        </p>

                        <p>
                            <label for="texel_author">' . esc_html__( 'Author', 'texel' ) . '</label>
                            <br>
                            <select id="texel_author" name="texel[post_author]">';

                                // Get all users
                                $users = get_users( [ 'orderby' => 'display_name' ] );
    foreach ( $users as $user ) {
        $roles        = $user->roles ?? [];
        $primary_role = ( ! empty( $roles ) && is_array( $roles ) ) ? ucfirst( reset( $roles ) ) : 'No Role';
        $selected     = ( (int) $user->ID === (int) $post->post_author ) ? 'selected' : '';
        echo '<option value="' . esc_attr( $user->ID ) . '" ' . esc_attr( $selected ) . '>';
        echo esc_html( $user->display_name ) . ' (' . esc_html( $primary_role ) . ' - ID: ' . esc_html( $user->ID ) . ')';
        echo '</option>';
    }

                            echo '</select>
                        </p>

                        <p>
                            <label for="texel_excerpt">' . esc_html__( 'Excerpt', 'texel' ) . '</label>
                            <br>
                            <textarea id="texel_excerpt" name="texel[post_excerpt]" rows="3" cols="80" class="large-text">' . esc_textarea( $post->post_excerpt ) . '</textarea>
                        </p>';

                        // Post Type (moved to end of Content section)
                        $public_post_types = get_post_types( [ 'public' => true ], 'objects' );

                        echo '<p>
                            <label for="texel_post_type">' . esc_html__( 'Post Type', 'texel' ) . '</label>
                            <br>
                            <select id="texel_post_type" name="texel[post_type]">';
    foreach ( $public_post_types as $pt_slug => $pt_obj ) {
        $selected = ( $post->post_type === $pt_slug ) ? 'selected' : '';
        echo '<option value="' . esc_attr( $pt_slug ) . '" ' . esc_attr( $selected ) . '>' . esc_html( $pt_obj->labels->singular_name ) . ' (' . esc_html( $pt_slug ) . ')</option>';
    }
                            echo '</select>
                        </p>
                        <p class="texel-description texel-warning">' . esc_html__( 'Changing the post type may cause data loss, including taxonomies, meta fields, and functionality from plugins or themes. Make sure to backup your data first.', 'texel' ) . '</p>
                    </div>
                    <hr class="texel-section-separator">
                </div>';
                    // Bottom section - Meta Fields
    echo '<div class="texel-meta-section">';
    echo '<h2 class="texel-section-header">' . esc_html__( 'Meta Fields', 'texel' ) . '</h2>';
    echo '<div class="texel-section-content">';
    echo '<table class="texel-form-table"><tbody>';

    $meta = get_post_meta( $post->ID );
    echo '<tr><th>' . esc_html__( 'Meta Fields', 'texel' ) . '</th><td>';
    foreach ( $meta as $key => $vals ) {
        foreach ( $vals as $val ) {
            echo '<label>' . esc_html( $key ) . '</label><br>';
            echo '<input type="text" name="texel[meta][' . esc_attr( $key ) . '][]" value="' . esc_attr( $val ) . '" class="regular-text"><br><br>';
        }
    }
    echo '</td></tr>';

    echo '</tbody></table>';

    echo '<p><input type="submit" class="button button-primary" value="' . esc_attr__( 'Save Changes', 'texel' ) . '"></p>';
    echo '</div>';
    echo '</div>';
    echo '</div>';

    // Right column - Featured Image
    echo '<div><div class="texel-featured-image-section">
        <h2 class="texel-section-header">' . esc_html__( 'Featured Image', 'texel' ) . '</h2>

        <div class="texel-section-content">
            <div class="texel-featured-image-container">';

                // Get current featured image
                $thumbnail_id  = get_post_thumbnail_id( $post->ID );
                $thumbnail_url = $thumbnail_id ? wp_get_attachment_image_url( $thumbnail_id, 'thumbnail' ) : '';
                $thumbnail_alt = $thumbnail_id ? get_post_meta( $thumbnail_id, '_wp_attachment_image_alt', true ) : '';

    if ( $thumbnail_url ) {
        echo '<div class="texel-current-featured-image">
                        <img src="' . esc_url( $thumbnail_url ) . '" alt="' . esc_attr( $thumbnail_alt ) . '" class="texel-featured-image-preview">
                        <button type="button" class="button texel-remove-featured-image" data-post-id="' . esc_attr( $post->ID ) . '">' . esc_html__( 'Remove', 'texel' ) . '</button>
                    </div>';
    }

                echo '<div class="texel-featured-image-upload">
                    <input type="hidden" name="texel[featured_image]" id="texel_featured_image" value="' . esc_attr( $thumbnail_id ) . '">
                    <button type="button" class="button texel-upload-featured-image" id="texel-upload-btn">' . ( $thumbnail_id ? esc_html__( 'Change Image', 'texel' ) : esc_html__( 'Set Featured Image', 'texel' ) ) . '</button>
                    <p class="texel-description">' . esc_html__( 'Upload or select an image from the media library.', 'texel' ) . '</p>
                </div>
            </div>

            <div class="texel-attachments-section">
                <h3>' . esc_html__( 'Additional Attachments', 'texel' ) . '</h3>
                <p>
                    <button type="button" class="texel-manage-attachments-button button button-secondary">' . esc_html__( 'Manage Media', 'texel' ) . '</button>
                </p>
                <div class="texel-attachments-gallery">
                    ' . wp_kses_post( texel_show_attachments( $post->ID ) ) . '
                </div>
                <p class="texel-description">' . esc_html__( 'Manage additional images attached to this post. The featured image is excluded from this list.', 'texel' ) . '</p>
            </div>
        </div>
    </div>

    <hr class="texel-section-separator">

    <div class="texel-taxonomies-section">
        <h2 class="texel-section-header">' . esc_html__( 'Taxonomies', 'texel' ) . '</h2>
        <div class="texel-section-content">';

            $taxonomies = get_object_taxonomies( $post->post_type, 'objects' );

    if ( ! empty( $taxonomies ) ) {
        foreach ( $taxonomies as $tax ) {
            echo '<p><label>' . esc_html( $tax->labels->singular_name ) . '</label></p>';
            $terms     = wp_get_post_terms( $post->ID, $tax->name, [ 'fields' => 'ids' ] );
            $all_terms = get_terms(
                [
                    'taxonomy'   => $tax->name,
                    'hide_empty' => false,
                ]
            );

            if ( ! empty( $all_terms ) ) {
                echo '<select name="texel[tax][' . esc_attr( $tax->name ) . '][]" multiple size="8">';
                foreach ( $all_terms as $term ) {
                    $selected = in_array( $term->term_id, $terms, true ) ? 'selected' : '';
                    echo '<option value="' . esc_attr( $term->term_id ) . '" ' . esc_attr( $selected ) . '>' . esc_html( $term->name ) . '</option>';
                }
                echo '</select>';
                echo '<p class="texel-description">' . esc_html__( 'Hold ', 'texel' ) . '<kbd>Ctrl</kbd>' . esc_html__( ' (Windows) or ', 'texel' ) . '<kbd>Cmd</kbd>' . esc_html__( ' (Mac) to select multiple.', 'texel' ) . '</p>';
            } else {
                echo '<p class="texel-description">' . esc_html__( 'No terms available for this taxonomy.', 'texel' ) . '</p>';
            }
        }
    } else {
        echo '<p>' . esc_html__( 'Taxonomies', 'texel' ) . '</p>';
        echo '<p class="texel-description">' . esc_html__( 'This post type has no taxonomies.', 'texel' ) . '</p>';
    }

        echo '</div>
    </div>
    </div>';

    echo '</div>'; // End grid container

    echo '</form>';

    echo '</div>';
}

/**
 * Show post attachments (excluding featured image)
 */
function texel_show_attachments( $post_id ) {
    // Get featured image ID to exclude it
    $featured_image_id = get_post_thumbnail_id( $post_id );

    // Try using get_attached_media() first (more reliable for attachments)
    $attachments = get_attached_media( 'image', $post_id );

    // If no attachments found, try the traditional get_posts method as fallback
    if ( empty( $attachments ) ) {
        $args = [
            'post_type'      => 'attachment',
            'numberposts'    => -1,
            'post_status'    => 'inherit', // Attachments have 'inherit' status
            'post_parent'    => $post_id,
            'post_mime_type' => 'image',
            'orderby'        => 'menu_order',
            'order'          => 'ASC',
        ];

        // Only exclude featured image if it exists
        if ( $featured_image_id ) {
            // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_exclude -- Excluding featured image from attachment list is necessary for UX
            $args['exclude'] = $featured_image_id;
        }

        $attachments = get_posts( $args );
    }

    $output = '';

    // Debug output (remove in production)
    if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
        $output .= '<!-- Debug: Found ' . count( $attachments ) . ' attachments for post ' . $post_id . ' (featured image ID: ' . $featured_image_id . ') -->';
    }

    if ( $attachments ) {
        foreach ( $attachments as $attachment ) {
            // Skip if this is the featured image
            if ( $featured_image_id && (int) $attachment->ID === (int) $featured_image_id ) {
                continue;
            }

            $thumbnail_data = wp_get_attachment_image_src( $attachment->ID, 'thumbnail' );
            $full_data      = wp_get_attachment_image_src( $attachment->ID, 'full' );
            $thumbnail_url  = $thumbnail_data ? $thumbnail_data[0] : '';
            $full_url       = $full_data ? $full_data[0] : '';
            $alt_text_meta  = get_post_meta( $attachment->ID, '_wp_attachment_image_alt', true );
            $alt_text       = $alt_text_meta ? $alt_text_meta : '';

            $output .= '<div class="texel-attachment-item" data-attachment-id="' . esc_attr( $attachment->ID ) . '">';
            $output .= '<img loading="lazy" src="' . esc_url( $thumbnail_url ) . '" alt="' . esc_attr( $alt_text ) . '" width="150" height="150">';
            $output .= '<button type="button" class="texel-remove-attachment button button-small" data-attachment-id="' . esc_attr( $attachment->ID ) . '">' . esc_html__( 'Remove', 'texel' ) . '</button>';
            $output .= '</div>';
        }
    }

    return $output;
}


/**
 * AJAX handler for removing attachments
 */
function texel_remove_attachment() {
    // Verify nonce
    if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ?? '' ) ), 'texel_ajax_nonce' ) ) {
        wp_die( esc_html__( 'Security check failed', 'texel' ) );
    }

    $attachment_id = intval( sanitize_text_field( wp_unslash( $_POST['attachment_id'] ?? 0 ) ) );
    $post_id       = intval( sanitize_text_field( wp_unslash( $_POST['post_id'] ?? 0 ) ) );

    if ( ! $attachment_id || ! $post_id ) {
        wp_send_json_error( __( 'Invalid attachment or post ID', 'texel' ) );
    }

    // Verify user has permission to edit the post
    if ( ! current_user_can( 'edit_post', $post_id ) ) {
        wp_send_json_error( __( 'Permission denied', 'texel' ) );
    }

    // Verify the attachment belongs to the post
    $attachment = get_post( $attachment_id );
    if ( ! $attachment || $attachment->post_type !== 'attachment' || (int) $attachment->post_parent !== $post_id ) {
        wp_send_json_error( __( 'Attachment does not belong to this post', 'texel' ) );
    }

    // Remove attachment from post (but don't delete the file)
    $result = wp_update_post(
        [
            'ID'          => $attachment_id,
            'post_parent' => 0,
        ]
    );

    if ( $result ) {
        wp_send_json_success();
    } else {
        wp_send_json_error( __( 'Failed to remove attachment', 'texel' ) );
    }
}
add_action( 'wp_ajax_texel_remove_attachment', 'texel_remove_attachment' );

/**
 * Save post edits
 */
function texel_save_post( int $post_id, array $data ) {
    // Handle post type change (with caution)
    $current_post  = get_post( $post_id );
    $new_post_type = sanitize_text_field( $data['post_type'] ?? $current_post->post_type );

    // Only change post type if it's different and valid
    if ( $new_post_type !== $current_post->post_type && post_type_exists( $new_post_type ) ) {
        // Verify user has permission to edit this post type
        $post_type_object = get_post_type_object( $new_post_type );
        if ( $post_type_object && current_user_can( $post_type_object->cap->edit_post, $post_id ) ) {
            // Change post type
            $result = set_post_type( $post_id, $new_post_type );

            if ( $result ) {
                // Add admin notice for successful change
                add_action(
                    'admin_notices',
                    function () use ( $current_post, $new_post_type ) {
                        $current_type_obj = get_post_type_object( $current_post->post_type );
                        $new_type_obj     = get_post_type_object( $new_post_type );
                        $current_name     = $current_type_obj ? $current_type_obj->labels->singular_name : $current_post->post_type;
                        $new_name         = $new_type_obj ? $new_type_obj->labels->singular_name : $new_post_type;

                        echo '<div class="notice notice-warning is-dismissible">';
                        echo '<p><strong>' . esc_html__( 'Post Type Changed', 'texel' ) . '</strong></p>';
                        echo '<p>' . ( sprintf(
                            /* translators: %1$s is the old post type name, %2$s is the new post type name */
                            esc_html__( 'Post type has been changed from "%1$s" to "%2$s". Please review taxonomies and meta fields as some data may have been lost.', 'texel' ),
                            esc_html( $current_name ),
                            esc_html( $new_name )
                        ) ) . '</p>';
                        echo '</div>';
                    }
                );

                // Redirect back to the edit page to refresh with new post type
                wp_safe_redirect(
                    wp_nonce_url(
                        add_query_arg(
                            [
                                'page'              => 'texel',
                                'action'            => 'edit',
                                'post_id'           => $post_id,
                                'post_type_changed' => '1',
                            ],
                            admin_url( 'admin.php' )
                        ),
                        'texel_admin_nonce'
                    )
                );
                exit;
            }
        }
    }

    $postarr = [
        'ID'           => $post_id,
        'post_title'   => sanitize_text_field( $data['post_title'] ?? '' ),
        'post_content' => wp_kses_post( $data['post_content'] ?? '' ),
        'post_excerpt' => sanitize_textarea_field( $data['post_excerpt'] ?? '' ),
        'post_author'  => intval( $data['post_author'] ?? get_current_user_id() ),
    ];
    wp_update_post( $postarr );

    // Taxonomies
    if ( ! empty( $data['tax'] ) ) {
        foreach ( $data['tax'] as $tax => $terms ) {
            $terms = array_map( 'intval', (array) $terms );
            wp_set_post_terms( $post_id, $terms, $tax );
        }
    }

    // Featured Image
    $featured_image = intval( $data['featured_image'] ?? 0 );
    if ( $featured_image > 0 ) {
        set_post_thumbnail( $post_id, $featured_image );
    } elseif ( isset( $data['featured_image'] ) && empty( $data['featured_image'] ) ) {
        delete_post_thumbnail( $post_id );
    }

    // Meta
    if ( ! empty( $data['meta'] ) ) {
        foreach ( $data['meta'] as $key => $vals ) {
            delete_post_meta( $post_id, $key );
            foreach ( $vals as $val ) {
                update_post_meta( $post_id, $key, sanitize_text_field( $val ) );
            }
        }
    }
}
