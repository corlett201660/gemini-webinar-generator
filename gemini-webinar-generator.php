<?php
/**
 * Plugin Name:       Gemini Webinar Generator
 * Description:       Creates a "Webinar Scripts" post type and generates content, PDFs, and SVG graphics using the Gemini API.
 * Version:           8.7.6 (Workflow Safety)
 * Author:            AI Assistant & User Collaboration
 */

if (!defined('ABSPATH')) { exit; }

require_once __DIR__ . '/vendor/autoload.php';

// Constants
define('GWG_OPTION_NAME', 'gwg_api_key');
define('GWG_PDF_META_KEY', '_gwg_pdf_handouts');
define('GWG_PDF_TIMESTAMP_KEY', '_gwg_pdf_last_updated');
define('GWG_PRESENTER_DETAILS_KEY', '_gwg_presenter_details');
define('GWG_SVG_META_KEY', '_gwg_webinar_svg');

// Define an array of meta keys to be versioned.
function gwg_get_versioned_meta_keys() {
    return [
        '_webinar_promise',
        '_key_definitions',
        '_webinar_length',
        '_presenter_count',
        GWG_PRESENTER_DETAILS_KEY,
        GWG_SVG_META_KEY,
        '_audio_download_url'
    ];
}

// ------------------------------------------------------------------
// SECTION 0: DOWNLOAD HANDLERS (PDF & ZIP)
// ------------------------------------------------------------------
add_action('init', 'gwg_handle_forced_download');
function gwg_handle_forced_download() {
    if (isset($_GET['gwg_download']) && isset($_GET['post_id'])) {
        $post_id = intval($_GET['post_id']);
        $doc_type = sanitize_key($_GET['gwg_download']);
        if (!$post_id || !$doc_type) wp_die('Invalid download link.');
        $upload_dir = wp_upload_dir();
        $pdf_dir = $upload_dir['basedir'] . '/gwg-handouts/' . $post_id;
        $filenames = [ 'script' => 'webinar-script.pdf', 'summary' => 'executive-summary.pdf', 'blueprint' => 'implementation-blueprint.pdf', 'glossary' => 'key-definitions-glossary.pdf' ];
        if (!isset($filenames[$doc_type])) wp_die('Invalid document type.');
        $filepath = $pdf_dir . '/' . $filenames[$doc_type];
        if (file_exists($filepath)) {
            header('Content-Description: File Transfer');
            header('Content-Type: application/pdf');
            header('Content-Disposition: attachment; filename="' . basename($filepath) . '"');
            header('Expires: 0');
            header('Cache-Control: must-revalidate');
            header('Pragma: public');
            header('Content-Length: ' . filesize($filepath));
            flush();
            readfile($filepath);
            exit;
        } else {
            wp_die('File not found. Please try regenerating the handouts.');
        }
    }
    if (isset($_GET['gwg_download_zip']) && isset($_GET['post_id'])) {
        $post_id = intval($_GET['post_id']);
        if (!$post_id) wp_die('Invalid ZIP download link.');
        gwg_serve_zip_archive($post_id);
    }
}
function gwg_serve_zip_archive($post_id) {
    if (!class_exists('ZipArchive')) {
        wp_die('The ZipArchive PHP extension is required but not enabled on this server.');
    }
    $pdf_files = get_post_meta($post_id, GWG_PDF_META_KEY, true);
    if (empty($pdf_files) || !is_array($pdf_files)) {
        wp_die('No PDF handouts found to generate a ZIP file.');
    }
    $upload_dir = wp_upload_dir();
    $source_dir = $upload_dir['basedir'] . '/gwg-handouts/' . $post_id;
    $zip_filename = 'Webinar-' . $post_id . '-Handouts.zip';
    $zip_filepath = $source_dir . '/' . $zip_filename;
    $zip = new ZipArchive();
    if ($zip->open($zip_filepath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== TRUE) {
        wp_die('Failed to create the ZIP archive.');
    }
    foreach ($pdf_files as $file_url) {
        $file_path = str_replace($upload_dir['baseurl'], $upload_dir['basedir'], $file_url);
        if (file_exists($file_path)) {
            $zip->addFile($file_path, basename($file_path));
        }
    }
    $zip->close();
    if (file_exists($zip_filepath)) {
        header('Content-Type: application/zip');
        header('Content-Disposition: attachment; filename="' . $zip_filename . '"');
        header('Content-Length: ' . filesize($zip_filepath));
        flush();
        readfile($zip_filepath);
        unlink($zip_filepath);
        exit;
    } else {
        wp_die('Could not create or find the ZIP file for download.');
    }
}

// ------------------------------------------------------------------
// SECTION 1: PLUGIN ACTIVATION & SHORTCODE
// ------------------------------------------------------------------
register_activation_hook(__FILE__, 'gwg_plugin_activation');
function gwg_plugin_activation() {
    // 1. Create the default page
    $page_slug = 'webinars';
    if (get_page_by_path($page_slug) === null) {
        wp_insert_post([ 
            'post_title' => 'Webinars', 
            'post_content' => '[webinar_archive]', 
            'post_status' => 'publish', 
            'post_author' => 1, 
            'post_type' => 'page', 
            'post_name' => $page_slug, 
        ]);
    }
    
    // 2. Register the post type so WP knows about it before flushing
    gwg_register_post_type();
    
    // 3. Flush the rewrite rules
    flush_rewrite_rules();
}

add_shortcode('webinar_archive', 'gwg_webinar_archive_shortcode');
function gwg_webinar_archive_shortcode() {
    $args = [ 'post_type' => 'webinar', 'post_status' => 'publish', 'posts_per_page' => -1, 'orderby' => 'title', 'order' => 'ASC' ];
    $webinars = new WP_Query($args);
    ob_start();
    if ($webinars->have_posts()) {
        echo '<div class="webinar-archive-cards container-fluid"><div class="row">'; 
        while ($webinars->have_posts()) {
            $webinars->the_post();
            $svg_code = get_post_meta(get_the_ID(), GWG_SVG_META_KEY, true);
            echo '<div class="col-md-6 col-lg-4 mb-4 d-flex align-items-stretch">';
            echo '  <div class="card w-100">';
            if ($svg_code) {
                echo str_replace('<svg', '<svg class="card-img-top"', $svg_code);
            }
            echo '    <div class="card-body d-flex flex-column">';
            echo '      <h5 class="card-title">' . get_the_title() . '</h5>';
            echo '      <p class="card-text flex-grow-1">' . get_the_excerpt() . '</p>';
            echo '      <a href="' . get_permalink() . '" class="btn btn-primary mt-auto">View Webinar</a>';
            echo '    </div>';
            echo '  </div>';
            echo '</div>';
        }
        echo '</div></div>';
    } else {
        echo '<p>No webinar scripts have been published yet.</p>';
    }
    wp_reset_postdata();
    return ob_get_clean();
}

// ------------------------------------------------------------------
// SECTION 2: SETTINGS PAGE & ADMIN NOTICE
// ------------------------------------------------------------------
add_action('admin_notices', 'gwg_admin_notice_missing_key');
function gwg_admin_notice_missing_key() {
    if (current_user_can('manage_options') && !get_option(GWG_OPTION_NAME)) {
        $settings_page_url = admin_url('options-general.php?page=gemini-generator');
        echo '<div class="notice notice-warning is-dismissible"><p><strong>Gemini Webinar Generator:</strong> Please <a href="' . esc_url($settings_page_url) . '">enter your API key</a> to enable script generation.</p></div>';
    }
}
add_action('admin_menu', 'gwg_register_settings_page');
function gwg_register_settings_page() {
    add_options_page('Gemini Generator Settings', 'Gemini Generator', 'manage_options', 'gemini-generator', 'gwg_render_settings_page_html');
}
add_action('admin_init', 'gwg_register_settings');
function gwg_register_settings() {
    register_setting('gwg_settings_group', GWG_OPTION_NAME, 'sanitize_text_field');
    add_settings_section('gwg_api_key_section', 'API Key Configuration', 'gwg_render_section_text', 'gemini-generator');
    add_settings_field('gwg_api_key_field', 'Gemini API Key', 'gwg_render_api_key_field_html', 'gemini-generator', 'gwg_api_key_section');
}
function gwg_render_settings_page_html() {
    ?> <div class="wrap"><h1>Gemini Generator Settings</h1><form action="options.php" method="post"><?php settings_fields('gwg_settings_group'); do_settings_sections('gemini-generator'); submit_button('Save API Key'); ?></form></div> <?php
}
function gwg_render_section_text() {
    echo '<p>Please enter your API key from the <a href="https://aistudio.google.com/app/apikey" target="_blank">Google AI Studio</a>.</p>';
}
function gwg_render_api_key_field_html() {
    $api_key = get_option(GWG_OPTION_NAME);
    echo '<input type="password" name="' . esc_attr(GWG_OPTION_NAME) . '" value="' . esc_attr($api_key) . '" size="50">';
}

// ------------------------------------------------------------------
// SECTION 3: CUSTOM POST TYPE 'webinar'
// ------------------------------------------------------------------
add_action('init', 'gwg_register_post_type', 0);
function gwg_register_post_type() {
    $labels = [ 'name' => 'Webinar Scripts', 'singular_name' => 'Webinar Script', 'menu_name' => 'Webinar Scripts', 'add_new_item' => 'Add New Webinar Script' ];
    $args = [ 'label' => 'Webinar Script', 'labels' => $labels, 'supports' => ['title', 'editor', 'excerpt', 'revisions'], 'public' => true, 'show_ui' => true, 'menu_icon' => 'dashicons-format-video', 'rewrite' => ['slug' => 'webinars'] ];
    register_post_type('webinar', $args);
}

// ------------------------------------------------------------------
// SECTION 4: META BOXES
// ------------------------------------------------------------------
add_action('add_meta_boxes', 'gwg_add_meta_boxes');
function gwg_add_meta_boxes() {
    add_meta_box('gwg_generator_metabox', 'Gemini Content & Handouts', 'gwg_render_generator_meta_box_html', 'webinar', 'side', 'high');
    add_meta_box('gwg_params_metabox', 'Script Parameters', 'gwg_render_params_meta_box_html', 'webinar', 'normal', 'high');
    global $post;
    if (!empty($post->post_content)) {
        add_meta_box('gwg_revision_metabox', 'Revision Notes for Next Draft', 'gwg_render_revision_meta_box_html', 'webinar', 'normal', 'default');
    }
}
function gwg_render_generator_meta_box_html($post) {
    wp_nonce_field('gwg_ajax_nonce', 'gwg_ajax_nonce_field');
    $button_text = empty($post->post_content) ? 'Save & Generate First Draft' : 'Save & Generate Next Draft';
    $has_content = !empty($post->post_content);
    $pdf_handouts = get_post_meta($post->ID, GWG_PDF_META_KEY, true);
    $pdf_timestamp = get_post_meta($post->ID, GWG_PDF_TIMESTAMP_KEY, true);
    $current_svg = get_post_meta($post->ID, GWG_SVG_META_KEY, true);
    ?>
    <div style="padding:10px;">
        <p>Generate a new script draft using the parameters below.</p>
        <button type="button" id="gwg-generate-btn" class="button button-primary button-large" style="width:100%;text-align:center;margin-top:10px;"><?php echo esc_html($button_text); ?></button>
        <?php if ($has_content) : ?>
        <hr style="margin: 20px 0;">
        <p>Manually regenerate assets or the SVG graphic.</p>
        <button type="button" id="gwg-generate-assets-btn" class="button button-secondary button-large" style="width:100%;text-align:center;">Regenerate All Handouts</button>
        <p class="description" style="text-align:center; margin-top: 5px;">Use this if you manually edited the script.</p>
        
        <button type="button" id="gwg-generate-svg-btn" class="button button-secondary" style="width:100%;text-align:center; margin-top: 10px;">Regenerate SVG Graphic</button>
        <?php if ($current_svg) : ?>
            <div id="gwg-svg-preview-wrapper" style="margin-top: 15px; padding: 10px; border: 1px solid #ddd; background: #f9f9f9;">
                <strong>Current Graphic:</strong>
                <div id="gwg-svg-preview" style="text-align:center; padding:10px 0; max-height: 150px; overflow:hidden;">
                    <?php echo $current_svg; ?>
                </div>
            </div>
        <?php endif; ?>
        <?php endif; ?>
        <span id="gwg-spinner" class="spinner" style="float: none; vertical-align: middle; margin: 4px 0 0 10px;"></span>
        <div id="gwg-status" style="margin-top:10px;font-weight:bold;text-align:center;"></div>
        <?php if (!empty($pdf_handouts) && is_array($pdf_handouts)) : ?>
        <div id="gwg-pdf-links" style="margin-top: 15px; padding-top: 10px; border-top: 1px solid #ddd;">
            <strong>Generated Handouts:</strong>
            <?php if ($pdf_timestamp) : ?>
                <p class="description" style="margin-bottom: 5px;">Last Updated: <?php echo esc_html(date_i18n(get_option('date_format') . ' @ ' . get_option('time_format'), $pdf_timestamp)); ?></p>
            <?php endif; ?>
            <ul style="margin-top: 5px; list-style-type: disc; padding-left: 20px;">
                <?php foreach ($pdf_handouts as $key => $url) : ?>
                    <li><a href="<?php echo esc_url($url); ?>" target="_blank"><?php echo esc_html(ucwords(str_replace('_', ' ', $key))); ?></a></li>
                <?php endforeach; ?>
            </ul>
        </div>
        <?php endif; ?>
    </div>
    <?php
}
function gwg_render_revision_meta_box_html($post) {
    ?>
    <div style="padding: 10px;">
        <textarea id="gwg_revision_notes" style="width: 100%; height: 150px;" placeholder="e.g., Make the introduction more impactful..."></textarea>
        <div id="selectionHelper">
            <span>Feedback for selected text:</span>
            <div class="feedback-icons">
                 <button type="button" class="feedback-icon-btn" title="Add Note" data-feedback-type="NOTE"><span class="dashicons dashicons-sticky"></span></button>
                 <button type="button" class="feedback-icon-btn" title="Emphasize" data-feedback-type="EMPHASIZE"><span class="dashicons dashicons-star-filled"></span></button>
                 <button type="button" class="feedback-icon-btn" title="Rephrase" data-feedback-type="REPHRASE"><span class="dashicons dashicons-edit"></span></button>
                 <button type="button" class="feedback-icon-btn" title="Like" data-feedback-type="LIKE"><span class="dashicons dashicons-thumbs-up"></span></button>
                 <button type="button" class="feedback-icon-btn" title="Delete" data-feedback-type="DELETE"><span class="dashicons dashicons-trash"></span></button>
            </div>
        </div>
    </div>
    <?php
}
function gwg_render_params_meta_box_html($post) {
    wp_nonce_field('gwg_save_meta_data', 'gwg_meta_nonce');
    $promise = get_post_meta($post->ID, '_webinar_promise', true);
    $definitions = get_post_meta($post->ID, '_key_definitions', true);
    $length = get_post_meta($post->ID, '_webinar_length', true);
    $presenter_count = get_post_meta($post->ID, '_presenter_count', true) ?: 1;
    $presenter_details = get_post_meta($post->ID, GWG_PRESENTER_DETAILS_KEY, true);
    $audio_url = get_post_meta($post->ID, '_audio_download_url', true);
    ?>
    <table class="form-table">
        <tbody>
            <tr><th><label for="webinar_promise">Webinar Promise</label></th><td><textarea name="webinar_promise" id="webinar_promise" class="large-text" rows="4"><?php echo esc_textarea($promise); ?></textarea><p class="description">Enter the core promise. If blank, the post title will be used.</p></td></tr>
            <tr><th><label for="key_definitions">Key Definitions</label></th><td><textarea name="key_definitions" id="key_definitions" class="large-text" rows="6"><?php echo esc_textarea($definitions); ?></textarea><p class="description">Enter one per line, in the format: <strong>Term : Definition</strong></p></td></tr>
            <tr><th><label for="webinar_length">Webinar Length</label></th><td><select name="webinar_length" id="webinar_length"><option value="standard" <?php selected($length, 'standard'); ?>>Standard</option><option value="short" <?php selected($length, 'short'); ?>>Short</option><option value="long" <?php selected($length, 'long'); ?>>Long</option></select></td></tr>
            <tr><th><label for="presenter_count">Number of Presenters</label></th>
                <td>
                    <select name="presenter_count" id="presenter_count">
                        <?php for ($i = 1; $i <= 5; $i++): ?>
                            <option value="<?php echo $i; ?>" <?php selected($presenter_count, $i); ?>><?php echo $i; ?></option>
                        <?php endfor; ?>
                    </select>
                </td>
            </tr>
        </tbody>
    </table>
    <div id="presenter-details-wrapper">
        <h3 class="presenter-details-title" style="padding:0 10px;">Presenter Details</h3>
        <?php for ($i = 1; $i <= 5; $i++): 
            $current_name = $presenter_details[$i]['name'] ?? '';
            $current_persona = $presenter_details[$i]['persona'] ?? '';
        ?>
        <div class="presenter-fields" data-presenter-id="<?php echo $i; ?>" style="display:none; padding:10px; border-top: 1px solid #eee;">
            <strong style="display:block; margin-bottom:10px;">Presenter <?php echo $i; ?></strong>
            <label for="presenter_name_<?php echo $i; ?>" style="display:inline-block; width:80px;">Name:</label>
            <input type="text" id="presenter_name_<?php echo $i; ?>" name="presenter_details[<?php echo $i; ?>][name]" value="<?php echo esc_attr($current_name); ?>" size="30" /><br><br>
            <label for="presenter_persona_<?php echo $i; ?>" style="display:inline-block; width:80px; vertical-align: top;">Persona:</label>
            <textarea id="presenter_persona_<?php echo $i; ?>" name="presenter_details[<?php echo $i; ?>][persona]" rows="2" cols="70" placeholder="e.g., The optimist who focuses on future opportunities."><?php echo esc_textarea($current_persona); ?></textarea>
        </div>
        <?php endfor; ?>
    </div>
    <table class="form-table">
        <tbody>
             <tr><th><label for="audio_download_url">Human Audio URL</label></th><td><input type="url" name="audio_download_url" id="audio_download_url" class="large-text" value="<?php echo esc_attr($audio_url); ?>"><p class="description">Optional URL to a downloadable voiceover file.</p></td></tr>
        </tbody>
    </table>
    <?php
}

// ------------------------------------------------------------------
// SECTION 5: SAVE & GENERATE LOGIC
// ------------------------------------------------------------------
add_action('save_post', 'gwg_save_meta_data_and_generate_script', 10, 3);
function gwg_save_meta_data_and_generate_script($post_id, $post, $update) {
    if (!isset($_POST['gwg_meta_nonce']) || !wp_verify_nonce($_POST['gwg_meta_nonce'], 'gwg_save_meta_data')) return;
    if ('webinar' !== $post->post_type) return;
    if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) return;
    if (wp_is_post_revision($post_id)) return;
    if (!current_user_can('edit_post', $post_id)) return;
    if (isset($_POST['webinar_promise'])) update_post_meta($post_id, '_webinar_promise', sanitize_textarea_field($_POST['webinar_promise']));
    if (isset($_POST['key_definitions'])) update_post_meta($post_id, '_key_definitions', sanitize_textarea_field($_POST['key_definitions']));
    if (isset($_POST['webinar_length'])) update_post_meta($post_id, '_webinar_length', sanitize_text_field($_POST['webinar_length']));
    if (isset($_POST['presenter_count'])) update_post_meta($post_id, '_presenter_count', intval($_POST['presenter_count']));
    if (isset($_POST['audio_download_url'])) update_post_meta($post_id, '_audio_download_url', esc_url_raw($_POST['audio_download_url']));
    if (isset($_POST['presenter_details']) && is_array($_POST['presenter_details'])) {
        $sanitized_details = [];
        foreach ($_POST['presenter_details'] as $index => $details) {
            $sanitized_details[intval($index)] = [ 'name' => sanitize_text_field($details['name']), 'persona' => sanitize_textarea_field($details['persona']) ];
        }
        update_post_meta($post_id, GWG_PRESENTER_DETAILS_KEY, $sanitized_details);
    }
    if (!isset($_POST['gwg_generate_after_save']) || $_POST['gwg_generate_after_save'] !== '1') return;
    $revision_notes = isset($_POST['gwg_revision_notes']) ? sanitize_textarea_field($_POST['gwg_revision_notes']) : '';
    $current_script = $post->post_content;
    $prompt = '';
    if (!empty($revision_notes) && !empty($current_script)) {
        $prompt = gwg_build_revision_prompt($revision_notes, $current_script);
    } else {
        $presenter_count = isset($_POST['presenter_count']) ? intval($_POST['presenter_count']) : 1;
        $presenter_details = isset($sanitized_details) ? $sanitized_details : get_post_meta($post_id, GWG_PRESENTER_DETAILS_KEY, true);
        $prompt_data = [ 'promise' => $_POST['webinar_promise'] ?? '', 'definitions' => $_POST['key_definitions'] ?? '', 'length' => $_POST['webinar_length'] ?? 'standard', 'presenter_count' => $presenter_count, 'presenter_details' => $presenter_details, 'title' => $post->post_title ];
        $prompt = gwg_build_gemini_prompt($prompt_data);
    }
    $apiKey = get_option(GWG_OPTION_NAME);
    if (empty($apiKey)) return;
    try {
        $generatedText = gwg_call_gemini_api($prompt, $apiKey);
        
        // As a new script is being generated, the old audio URL is now invalid.
        update_post_meta($post_id, '_audio_download_url', '');

        remove_action('save_post', 'gwg_save_meta_data_and_generate_script', 10);
        wp_update_post(['ID' => $post_id, 'post_content' => $generatedText]);
        add_action('save_post', 'gwg_save_meta_data_and_generate_script', 10, 3);
        gwg_generate_all_assets($post_id);
    } catch (Exception $e) {
        update_post_meta($post_id, '_gwg_api_error', $e->getMessage());
    }
}

// ------------------------------------------------------------------
// SECTION 5.5: ASSET GENERATION & AJAX
// ------------------------------------------------------------------
add_action('wp_ajax_gwg_generate_assets', 'gwg_ajax_generate_assets');
add_action('wp_ajax_gwg_generate_svg', 'gwg_ajax_generate_svg');

function gwg_ajax_generate_svg() {
    check_ajax_referer('gwg_ajax_nonce', 'nonce');
    $post_id = isset($_POST['post_id']) ? intval($_POST['post_id']) : 0;
    if (!$post_id || !current_user_can('edit_post', $post_id)) {
        wp_send_json_error('Invalid request or insufficient permissions.');
    }

    try {
        $webinar_title = get_the_title($post_id);
        $webinar_promise = get_post_meta($post_id, '_webinar_promise', true) ?: $webinar_title;

        if (empty($webinar_promise)) {
             wp_send_json_error('Webinar promise or title is required to generate an SVG.');
        }

        $apiKey = get_option(GWG_OPTION_NAME);
        if (empty($apiKey)) {
            throw new Exception('API Key is not configured.');
        }

        $svg_prompt = "Create a simple, abstract, visually appealing SVG icon representing the concept of '{$webinar_promise}'. The SVG should be square (viewBox='0 0 100 100'), use a limited and harmonious color palette (2-3 colors), have no external dependencies, be a single path or simple shapes, and be returned as raw SVG code only, starting with `<svg` and ending with `</svg>`. Do not include any other text, explanation, or markdown code fences.";
        $svg_code = gwg_call_gemini_api($svg_prompt, $apiKey);

        if (strpos(trim($svg_code), '<svg') === 0 && strpos(trim($svg_code), '</svg>') !== false) {
            update_post_meta($post_id, GWG_SVG_META_KEY, $svg_code);
            wp_send_json_success([
                'message' => 'SVG graphic regenerated successfully!',
                'svg_code' => $svg_code
            ]);
        } else {
            wp_send_json_error('The API did not return a valid SVG. Please try again.');
        }
    } catch (Exception $e) {
        wp_send_json_error($e->getMessage());
    }
}

function gwg_ajax_generate_assets() {
    check_ajax_referer('gwg_ajax_nonce', 'nonce');
    $post_id = isset($_POST['post_id']) ? intval($_POST['post_id']) : 0;
    if (!$post_id || !current_user_can('edit_post', $post_id)) {
        wp_send_json_error('Invalid request or insufficient permissions.');
    }
    if (get_post_type($post_id) !== 'webinar') {
        wp_send_json_error('Invalid post type for this action.');
    }
    try {
        $result = gwg_generate_all_assets($post_id);
        wp_send_json_success(['message' => 'Handouts generated successfully!', 'urls' => $result]);
    } catch (Exception $e) {
        wp_send_json_error($e->getMessage());
    }
}

function gwg_generate_all_assets($post_id) {
    $post = get_post($post_id);
    if (!$post || empty($post->post_content)) {
        throw new Exception('Script content is missing to generate assets.');
    }
    $webinar_title = get_the_title($post_id);
    $apiKey = get_option(GWG_OPTION_NAME);
    if (empty($apiKey)) {
        throw new Exception('API Key is not configured.');
    }
    
    $script_content = $post->post_content;
    $summary_prompt = "Summarize the following webinar script into a concise, one-page executive summary... \n\n---SCRIPT---\n" . $script_content;
    $summary_content = gwg_call_gemini_api($summary_prompt, $apiKey);
    $blueprint_prompt = "Based on the following webinar script, create a formal business blueprint document... \n\n---SCRIPT---\n" . $script_content;
    $blueprint_content = gwg_call_gemini_api($blueprint_prompt, $apiKey);
    $upload_dir = wp_upload_dir();
    $pdf_dir = $upload_dir['basedir'] . '/gwg-handouts/' . $post_id;
    $pdf_url_base = $upload_dir['baseurl'] . '/gwg-handouts/' . $post_id;
    if (!is_dir($pdf_dir)) { wp_mkdir_p($pdf_dir); }
    $pdf_urls = [];
    gwg_create_pdf($script_content, 'Webinar Script', $pdf_dir . '/webinar-script.pdf', $webinar_title);
    $pdf_urls['script'] = $pdf_url_base . '/webinar-script.pdf';
    gwg_create_pdf($summary_content, 'Executive Summary', $pdf_dir . '/executive-summary.pdf', $webinar_title);
    $pdf_urls['summary'] = $pdf_url_base . '/executive-summary.pdf';
    gwg_create_pdf($blueprint_content, 'Implementation Blueprint', $pdf_dir . '/implementation-blueprint.pdf', $webinar_title);
    $pdf_urls['blueprint'] = $pdf_url_base . '/implementation-blueprint.pdf';
    $key_definitions = get_post_meta($post_id, '_key_definitions', true);
    if (!empty($key_definitions)) {
        if (gwg_create_pdf($key_definitions, 'Key Definitions Glossary', $pdf_dir . '/key-definitions-glossary.pdf', $webinar_title, true)) {
            $pdf_urls['glossary'] = $pdf_url_base . '/key-definitions-glossary.pdf';
        }
    }
    update_post_meta($post_id, GWG_PDF_META_KEY, $pdf_urls);
    update_post_meta($post_id, GWG_PDF_TIMESTAMP_KEY, time());
    return $pdf_urls;
}
function gwg_call_gemini_api($prompt, $apiKey) {
    $geminiApiUrl = 'https://generativelanguage.googleapis.com/v1beta/models/gemini-2.5-pro:generateContent?key=' . $apiKey;
    $payload = json_encode(['contents' => [['parts' => [['text' => $prompt]]]]]);
    $response = wp_remote_post($geminiApiUrl, ['method' => 'POST', 'headers' => ['Content-Type' => 'application/json'], 'body' => $payload, 'timeout' => 120]);
    if (is_wp_error($response)) { throw new Exception($response->get_error_message()); }
    $body = wp_remote_retrieve_body($response);
    $responseData = json_decode($body, true);
    $generatedText = $responseData['candidates'][0]['content']['parts'][0]['text'] ?? null;
    if (is_null($generatedText)) { throw new Exception('No content received from API. Response: ' . $body); }
    return $generatedText;
}
function gwg_create_pdf($content, $doc_title, $filepath, $webinar_title = '', $is_glossary = false) {
    if (!class_exists(\Mpdf\Mpdf::class)) { throw new Exception('Mpdf library not found. Please install it via Composer.'); }
    $mpdf = new \Mpdf\Mpdf(['mode' => 'utf-8', 'format' => 'A4']);
    $mpdf->SetTitle($doc_title . ' - ' . $webinar_title);
    $title_page_html = '<div style="text-align: center; padding-top: 8cm;"><h1 style="font-size: 24pt;">' . esc_html($webinar_title) . '</h1><h2 style="font-size: 18pt; margin-top: 1cm;">' . esc_html($doc_title) . '</h2></div>';
    $mpdf->WriteHTML($title_page_html);
    $mpdf->AddPage();
    $stylesheet = "p { orphans: 3; widows: 3; } h1, h2, h3, h4, h5, h6 { page-break-after: avoid; }";
    $mpdf->WriteHTML($stylesheet, \Mpdf\HTMLParserMode::HEADER_CSS);
    $mpdf->WriteHTML('<h1>' . esc_html($doc_title) . '</h1><hr>');
    if ($is_glossary) {
        $lines = explode("\n", $content);
        $html = '';
        foreach ($lines as $line) {
            $trimmed_line = trim($line);
            if (!empty($trimmed_line) && strpos($trimmed_line, ':') !== false) {
                list($term, $def) = explode(':', $trimmed_line, 2);
                $html .= '<h3>' . esc_html(trim($term)) . '</h3><p>' . esc_html(trim($def)) . '</p>';
            }
        }
        if (empty($html)) { return false; }
        $mpdf->WriteHTML($html);
    } else {
        $html_content = wpautop(esc_html($content));
        $html_content = str_replace('**', '<strong>', $html_content);
        $mpdf->WriteHTML($html_content);
    }
    $mpdf->Output($filepath, \Mpdf\Output\Destination::FILE);
    return true;
}

// ------------------------------------------------------------------
// SECTION 6: ENQUEUE SCRIPTS & STYLES
// ------------------------------------------------------------------
add_action('wp_enqueue_scripts', 'gwg_enqueue_frontend_scripts');
function gwg_enqueue_frontend_scripts(){
    if (is_singular('webinar')) {
        wp_enqueue_style('font-awesome', 'https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css', [], '6.5.2');
        wp_enqueue_script('gwg-tts-script', plugin_dir_url(__FILE__) . 'tts-script.js', ['jquery'], '8.7.6', true);
    }
}
add_action('admin_head', 'gwg_add_admin_styles');
function gwg_add_admin_styles() {
    $screen = get_current_screen();
    if ($screen && $screen->post_type === 'webinar') {
        ?>
        <style>
            #selectionHelper { display: none; align-items: center; gap: 1rem; padding: 8px 12px; background-color: #f8f9fa; border: 1px solid #dee2e6; border-radius: 6px; box-shadow: 0 4px 8px rgba(0,0,0,0.1); margin-top: 10px; }
            .feedback-icon-btn { background: none; border: none; font-size: 1rem; color: #555d66; cursor: pointer; transition: color 0.2s; padding: 4px; }
            .feedback-icon-btn:hover { color: #c2402c; }
            .feedback-icon-btn .dashicons { font-size: 20px; vertical-align: middle; }
            .gwg-modal { position: fixed; z-index: 9999; left: 0; top: 0; width: 100%; height: 100%; overflow: auto; background-color: rgba(0,0,0,0.5); display: none; align-items: center; justify-content: center; }
            .gwg-modal-content { background-color: #fefefe; padding: 20px; border: 1px solid #888; width: 80%; max-width: 500px; border-radius: 4px; }
            .gwg-modal-header { display: flex; justify-content: space-between; align-items: center; border-bottom: 1px solid #eee; padding-bottom: 10px; margin-bottom: 20px; }
            .gwg-modal-header h2 { margin: 0; }
            .gwg-modal-close { color: #aaa; float: right; font-size: 28px; font-weight: bold; cursor: pointer; background: none; border: none; }
            .gwg-modal-close:hover, .gwg-modal-close:focus { color: black; }
            .gwg-modal-body #gwg-note-modal-quote { background-color: #f8f9fa; border-left: 5px solid #dee2e6; padding: 10px 15px; font-style: italic; color: #6c757d; max-height: 20vh; overflow-y: auto; margin-bottom: 1rem; }
            .gwg-modal-body textarea { width: 100%; }
            .gwg-modal-footer { border-top: 1px solid #eee; padding-top: 15px; margin-top: 20px; text-align: right; }
        </style>
        <?php
    }
}
add_action('admin_footer', 'gwg_add_admin_modals');
function gwg_add_admin_modals() {
    $screen = get_current_screen();
    if ($screen && $screen->post_type === 'webinar') {
        ?>
        <div class="gwg-modal" id="gwg-add-note-modal">
            <div class="gwg-modal-content">
                <div class="gwg-modal-header"><h2>Add Note</h2><button type="button" class="gwg-modal-close">&times;</button></div>
                <div class="gwg-modal-body">
                    <label>Regarding text:</label><blockquote id="gwg-note-modal-quote"></blockquote>
                    <label for="gwg-note-modal-input">Your Note:</label><textarea id="gwg-note-modal-input" rows="5"></textarea>
                </div>
                <div class="gwg-modal-footer"><button type="button" class="button gwg-modal-close">Cancel</button><button type="button" class="button button-primary" id="gwg-save-note-btn">Save Note</button></div>
            </div>
        </div>
        <?php
    }
}

add_action('admin_footer-post.php', 'gwg_add_admin_footer_scripts');
add_action('admin_footer-post-new.php', 'gwg_add_admin_footer_scripts');
function gwg_add_admin_footer_scripts() {
    $screen = get_current_screen();
    if (!$screen || $screen->post_type !== 'webinar') { return; }
    $post_id = get_the_ID();
    if (!$post_id) { return; }
    ?>
    <script type="text/javascript">
    jQuery(document).ready(function($) {
        var $metabox = $('#gwg_generator_metabox');

        // Handler for "Save & Generate"
        $metabox.on('click', '#gwg-generate-btn', function(e) {
            e.preventDefault();
            var audioUrl = $('#audio_download_url').val();
            var performGeneration = true;

            if (audioUrl && audioUrl.trim() !== '') {
                performGeneration = confirm('A Human Audio URL exists. Generating a new draft will clear this URL, as the audio will no longer match the script.\n\nDo you want to continue?');
            }

            if (performGeneration) {
                var $form = $('#post');
                if ($form.find('input[name="gwg_generate_after_save"]').length === 0) {
                    $form.append('<input type="hidden" name="gwg_generate_after_save" value="1" />');
                } else {
                     $form.find('input[name="gwg_generate_after_save"]').val('1');
                }
                
                $metabox.find('.spinner').addClass('is-active');
                $metabox.find('#gwg-status').text('Saving and generating...').css('color', '').show();
                
                $('#publish').click(); // Submit the form
            }
        });

        // Handler for "Regenerate All Handouts"
        $metabox.on('click', '#gwg-generate-assets-btn', function(e) {
            e.preventDefault();
            var $button = $(this);
            var $spinner = $metabox.find('.spinner');
            var $status = $metabox.find('#gwg-status');

            $button.prop('disabled', true);
            $spinner.addClass('is-active');
            $status.text('Regenerating handouts...').css('color', '').show();

            $.post(ajaxurl, {
                action: 'gwg_generate_assets',
                post_id: <?php echo esc_js($post_id); ?>,
                nonce: $('#gwg_ajax_nonce_field').val()
            }).done(function(response) {
                if (response.success) {
                    $status.text(response.data.message).css('color', 'green');
                    window.setTimeout(function(){ location.reload(); }, 1000); // Reload to show new PDF links
                } else {
                    $status.text('Error: ' + response.data).css('color', 'red');
                }
            }).fail(function() {
                $status.text('An unknown AJAX error occurred.').css('color', 'red');
            }).always(function() {
                $button.prop('disabled', false);
                $spinner.removeClass('is-active');
            });
        });

        // Handler for "Regenerate SVG Graphic"
        $metabox.on('click', '#gwg-generate-svg-btn', function(e) {
            e.preventDefault();
            var $button = $(this);
            var $spinner = $metabox.find('.spinner');
            var $status = $metabox.find('#gwg-status');

            $button.prop('disabled', true);
            $spinner.addClass('is-active');
            $status.text('Generating new SVG...').css('color', '').show();

            $.post(ajaxurl, {
                action: 'gwg_generate_svg',
                post_id: <?php echo esc_js($post_id); ?>,
                nonce: $('#gwg_ajax_nonce_field').val()
            }).done(function(response) {
                 if (response.success) {
                    $status.text(response.data.message).css('color', 'green');
                    var $previewDiv = $('#gwg-svg-preview');
                    if ($previewDiv.length > 0) {
                        $previewDiv.html(response.data.svg_code);
                    } else {
                        var newPreviewHTML = '<div id="gwg-svg-preview-wrapper" style="margin-top: 15px; padding: 10px; border: 1px solid #ddd; background: #f9f9f9;"><strong>Current Graphic:</strong><div id="gwg-svg-preview" style="text-align:center; padding:10px 0; max-height: 150px; overflow:hidden;">' + response.data.svg_code + '</div></div>';
                        $button.after(newPreviewHTML);
                    }
                } else {
                    $status.text('Error: ' + response.data).css('color', 'red');
                }
            }).fail(function() {
                $status.text('An unknown AJAX error occurred.').css('color', 'red');
            }).always(function() {
                $button.prop('disabled', false);
                $spinner.removeClass('is-active');
            });
        });
    });
    </script>
    <?php
}

// ------------------------------------------------------------------
// SECTION 7: PROMPT ENGINEERING LOGIC
// ------------------------------------------------------------------
function gwg_build_gemini_prompt($prompt_data) {
    $promise = !empty($prompt_data['promise']) ? $prompt_data['promise'] : $prompt_data['title'];
    $definitions_raw = $prompt_data['definitions'] ?? '';
    $length = $prompt_data['length'] ?? 'standard';
    $presenter_count = intval($prompt_data['presenter_count'] ?? 1);
    $presenter_details = $prompt_data['presenter_details'] ?? [];
    $presenter_instructions = '';
    if ($presenter_count > 1) {
        $presenter_roles_text = "**PRESENTER ROLES & THEMES**\nYou must assign dialogue according to the following presenter personas. Create a natural, flowing conversation, not a rigid turn-by-turn sequence. Dialogue for each presenter MUST begin with their name in ALL CAPS, followed by a colon (e.g., NAME:).\n\n";
        $valid_presenters = [];
        for ($i = 1; $i <= $presenter_count; $i++) {
            $name = !empty($presenter_details[$i]['name']) ? trim($presenter_details[$i]['name']) : 'PRESENTER ' . $i;
            $persona = !empty($presenter_details[$i]['persona']) ? trim($presenter_details[$i]['persona']) : 'Contributes to the discussion.';
            $valid_presenters[] = [ 'name' => $name, 'persona' => $persona ];
        }
        foreach ($valid_presenters as $presenter) {
            $presenter_roles_text .= '* **' . strtoupper(esc_html($presenter['name'])) . ':** ' . esc_html($presenter['persona']) . "\n";
        }
        $presenter_instructions = $presenter_roles_text;
    } else {
        $presenter_instructions = "**SOLO PRESENTER**\nThis is a solo presentation. Do NOT use any prefix like 'PRESENTER:'. Begin each line directly with the dialogue.";
    }
    $formatting_reqs = "Use square brackets for action cues like \"[SMILES]\". Also use markdown for emphasis like **bold** and *italics*, and for lists.";
    $definitions_formatted = '';
    if (!empty($definitions_raw)) { $def_lines = explode("\n", $definitions_raw); foreach ($def_lines as $line) { if (strpos($line, ':') !== false) { list($term, $def) = explode(':', $line, 2); $definitions_formatted .= '* **' . trim($term) . '**: ' . trim($def) . "\n"; } } }
    $length_instruction = 'The script should be well-balanced in detail, suitable for a 10-12 minute presentation.';
    if ($length === 'short') $length_instruction = 'The script must be concise and high-level, suitable for a 5-7 minute presentation.';
    if ($length === 'long') $length_instruction = 'The script must be comprehensive and in-depth, suitable for an 18-22 minute presentation.';
    $prompt = <<<PROMPT
**PRIMARY DIRECTIVE: Core Subject Matter**
The central theme of this script MUST be: "{$promise}". All content must be directly relevant to this specific subject.
**SECONDARY DIRECTIVE: Script Structure & Persona**
You are writing a script for a webinar. Channel the persona of DOC, a brilliant expert who communicates with wisdom, clarity, and calm authority. The script should be structured logically with an introduction, main body, and conclusion.
{$presenter_instructions}
**ADDITIONAL FORMATTING**
{$formatting_reqs}
**KEY DEFINITIONS TO INCLUDE**
{$definitions_formatted}
**LENGTH REQUIREMENT**
{$length_instruction}
PROMPT;
    return $prompt;
}
function gwg_build_revision_prompt($notes, $current_script) {
    $prompt = <<<PROMPT
You are a professional script editor...
--- USER REVISION NOTES ---
{$notes}
--- END NOTES ---
--- CURRENT DRAFT ---
{$current_script}
--- END DRAFT ---
PROMPT;
    return $prompt;
}

// ------------------------------------------------------------------
// SECTION 8: FRONT-END DISPLAY & FORMATTING
// ------------------------------------------------------------------
if (!class_exists('Parsedown')) { class Parsedown { function line($text) { $text = htmlspecialchars($text, ENT_NOQUOTES); $text = preg_replace('/\*\*(.*?)\*\*/s', '<strong>$1</strong>', $text); $text = preg_replace('/\*(.*?)\*/s', '<em>$1</em>', $text); return $text; } } }
add_filter('the_content', 'gwg_format_webinar_content', 9);
function gwg_format_webinar_content($content) {
    if (is_singular('webinar') && in_the_loop() && is_main_query()) {
        $post_id = get_the_ID();
        $svg_code = get_post_meta($post_id, GWG_SVG_META_KEY, true);
        $svg_html = '';
        if ($svg_code) {
            $svg_html = '<div class="webinar-featured-svg">' . $svg_code . '</div>';
        }
        $audio_url = get_post_meta($post_id, '_audio_download_url', true);
        $audio_button = !empty($audio_url) ? '<a href="' . esc_url($audio_url) . '" id="gwg-audio-download" class="button" target="_blank" download><i class="fas fa-user-voice"></i> Human Audio</a>' : '';
        $tts_controls = '<div id="gwg-tts-controls"><div class="btn-group"><button id="gwg-tts-play" class="button"><i class="fas fa-play"></i> Listen</button><button id="gwg-tts-pause" class="button" style="display:none;"><i class="fas fa-pause"></i> Pause</button><button id="gwg-tts-rewind" class="button" style="display:none;"><i class="fas fa-backward"></i> Rewind</button><button id="gwg-tts-stop" class="button" style="display:none;"><i class="fas fa-stop"></i> Stop</button><button id="gwg-tts-loop" class="button" title="Looping Off"><i class="fas fa-repeat"></i></button><a href="#" id="gwg-print-btn" class="button"><i class="fas fa-print"></i> Print Script</a>' . $audio_button . '</div><div id="gwg-tts-timer" style="display:none;"></div></div>';
        $pdf_handouts = get_post_meta($post_id, GWG_PDF_META_KEY, true);
        $pdf_timestamp = get_post_meta($post_id, GWG_PDF_TIMESTAMP_KEY, true);
        $pdf_html = '';
        if (!empty($pdf_handouts) && is_array($pdf_handouts)) {
            $pdf_html .= '<div id="gwg-handout-downloads">';
            $pdf_html .= '<h4>Webinar Handouts</h4>';
            if ($pdf_timestamp) { $pdf_html .= '<p class="handout-timestamp">Last Updated: ' . esc_html(date_i18n(get_option('date_format') . ' @ ' . get_option('time_format'), $pdf_timestamp)) . '</p>'; }
            $doc_order = ['script' => 'Webinar Script', 'summary' => 'Executive Summary', 'blueprint' => 'Implementation Blueprint', 'glossary' => 'Key Definitions Glossary'];
            foreach ($doc_order as $key => $label) {
                if (isset($pdf_handouts[$key])) {
                    $view_url = $pdf_handouts[$key];
                    $download_url = add_query_arg(['gwg_download' => $key, 'post_id' => $post_id], home_url());
                    $pdf_html .= '<div class="handout-item"><span class="handout-label">' . esc_html($label) . ':</span><a href="' . esc_url($view_url) . '" class="button" target="_blank">View</a><a href="' . esc_url($download_url) . '" class="button">Download</a></div>';
                }
            }
            $zip_download_url = add_query_arg(['gwg_download_zip' => '1', 'post_id' => $post_id], home_url());
            $pdf_html .= '<div class="handout-item-zip"><a href="' . esc_url($zip_download_url) . '" class="button button-primary"><i class="fas fa-file-archive" style="margin-right: 5px;"></i> Download All as ZIP</a></div>';
            $pdf_html .= '</div>';
        }
        $html = wpautop($content, false);
        $Parsedown = new Parsedown();
        $sentence_id_counter = 0;
        $html = preg_replace_callback(
            '|<p>(.*?)</p>|s',
            function ($matches) use ($Parsedown, &$sentence_id_counter) {
                $line = $matches[1];
                $wrap_sentences = function($text) use (&$sentence_id_counter) { $sentences = preg_split('/(?<=[.?!])\s+/', $text, -1, PREG_SPLIT_NO_EMPTY); $output = ''; foreach ($sentences as $sentence) { $output .= '<span class="sentence" id="sentence-' . $sentence_id_counter++ . '">' . $sentence . ' </span>'; } return $output; };
                $line_parsed_first = $Parsedown->line($line);
                $final_line = preg_replace('/(\[[^\]]+\])(?!\()/', '<span class="presenter-cue-inline">$1</span>', $line_parsed_first);
                if (preg_match('/^([A-Z\s]+:)(.*)/s', $line, $presenter_matches)) {
                    $presenter_name = esc_html(trim($presenter_matches[1]));
                    $presenter_name_attr = rtrim($presenter_name, ':');
                    $dialogue_raw = trim($presenter_matches[2]);
                    $dialogue_parsed = $Parsedown->line($dialogue_raw);
                    $final_dialogue = preg_replace('/(\[[^\]]+\])(?!\()/', '<span class="presenter-cue-inline">$1</span>', $dialogue_parsed);
                    return '<div class="presenter-line" data-presenter="' . esc_attr($presenter_name_attr) . '"><span class="presenter-name">' . $presenter_name . '</span><div class="dialogue">' . $wrap_sentences($final_dialogue) . '</div></div>';
                }
                if (strpos($line, '[') === 0 && substr(trim($line), -1) === ']') { return '<div class="presenter-cue">' . esc_html($line) . '</div>'; }
                if (strpos(trim($line), '*') === 0 || strpos(trim($line), '-') === 0) { return '<ul><li class="dialogue">' . $wrap_sentences($final_line) . '</li></ul>'; }
                return '<p class="dialogue">' . $wrap_sentences($final_line) . '</p>';
            },
            $html
        );
        return $svg_html . '<div class="script-text">' . $tts_controls . $pdf_html . $html . '</div>';
    }
    return $content;
}
add_action('wp_head', 'gwg_add_frontend_styles');
function gwg_add_frontend_styles() {
    if (is_singular('webinar')) {
        ?>
        <style>
            .webinar-featured-svg { margin-bottom: 2em; text-align: center; }
            .webinar-featured-svg svg { max-width: 100%; height: auto; max-height: 250px; border-radius: 4px; }
            #gwg-tts-controls { margin-bottom: 2em; padding-bottom: 1em; border-bottom: 1px solid #ddd; display: flex; align-items: center; gap: 15px; flex-wrap: wrap; }
            #gwg-tts-loop.active { background-color: #0073aa; color: #fff; box-shadow: inset 0 2px 4px rgba(0,0,0,0.15); }
            .speaking-sentence { background-color: #fff3cd !important; border-radius: 3px; }
            #gwg-handout-downloads { margin: 2em 0; padding: 1.5em; border: 1px solid #e0e0e0; border-radius: 4px; background-color: #f9f9f9; }
            #gwg-handout-downloads h4 { margin-top: 0; margin-bottom: 1em; }
            .handout-timestamp { font-size: 0.9em; color: #666; margin-top: -0.5em; margin-bottom: 1.5em; }
            .handout-item { display: flex; align-items: center; flex-wrap: wrap; gap: 10px; margin-bottom: 10px; }
            .handout-label { font-weight: bold; min-width: 200px; }
            #gwg-handout-downloads .button { margin-bottom: 0; }
            .handout-item-zip { margin-top: 1.5em; padding-top: 1.5em; border-top: 1px dashed #ccc; }
            @media print {
                header, footer, nav, aside, .sidebar, .comments-area, .webinar-featured-svg { display: none !important; }
                #gwg-tts-controls, #gwg-handout-downloads { display: none !important; }
                .script-text { width: 100%; margin: 0; padding: 0; border: none; box-shadow: none; }
                body { font-size: 12pt; color: #000; background: #fff; }
                a[href]:after { content: none !important; }
            }
        </style>
        <?php
    }
    
    global $post;
    if ( is_a( $post, 'WP_Post' ) && has_shortcode( $post->post_content, 'webinar_archive' ) ) {
        ?>
        <style>
             .card .card-img-top { border-bottom: 1px solid rgba(0,0,0,.125); max-height: 200px; }
        </style>
        <?php
    }
}

// ------------------------------------------------------------------
// SECTION 9: VERSION CONTROL INTEGRATION
// ------------------------------------------------------------------
// Save custom meta fields with a revision
add_action('save_post', 'gwg_save_revision_meta', 10, 2);
function gwg_save_revision_meta($post_id, $post) {
    if (wp_is_post_revision($post_id)) {
        $parent_id = wp_is_post_revision($post_id);
        if ($parent_id) {
            $parent = get_post($parent_id);
            if ($parent->post_type == 'webinar') {
                $meta_keys = gwg_get_versioned_meta_keys();
                foreach ($meta_keys as $meta_key) {
                    $meta_value = get_post_meta($parent_id, $meta_key, true);
                    if ($meta_value) {
                        add_metadata('post', $post_id, $meta_key, $meta_value);
                    }
                }
            }
        }
    }
}

// Restore custom meta fields from a revision
add_action('wp_restore_post_revision', 'gwg_restore_revision_meta', 10, 2);
function gwg_restore_revision_meta($post_id, $revision_id) {
    $meta_keys = gwg_get_versioned_meta_keys();
    foreach ($meta_keys as $meta_key) {
        $meta_value = get_metadata('post', $revision_id, $meta_key, true);
        if ($meta_value) {
            update_post_meta($post_id, $meta_key, $meta_value);
        } else {
            delete_post_meta($post_id, $meta_key);
        }
    }
}

// Add meta fields to the revision comparison screen
add_filter('_wp_post_revision_fields', 'gwg_add_revision_fields', 10, 2);
function gwg_add_revision_fields($fields, $post) {
    if ($post->post_type == 'webinar') {
        $fields['_webinar_promise'] = 'Webinar Promise';
        $fields['_key_definitions'] = 'Key Definitions';
    }
    return $fields;
}

// Display an admin notice after restoring a revision
add_action('admin_notices', 'gwg_revision_restored_notice');
function gwg_revision_restored_notice() {
    $screen = get_current_screen();
    if ($screen->id == 'webinar' && isset($_GET['revision'])) {
        echo '<div class="notice notice-info is-dismissible"><p>A previous version of this webinar script has been restored. Please use the "Regenerate All Handouts" button to ensure the PDFs match the restored content.</p></div>';
    }
}
