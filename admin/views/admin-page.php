<?php
/**
 * SearchFIT Admin Page
 *
 * Main admin page - single page layout.
 *
 * @package SearchFIT
 * @since   1.0.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// Get the webhook API key (auto-generated).
$searchfit_webhook_api_key = get_option( 'searchfit_webhook_api_key', '' );

// Generate one if it doesn't exist.
if ( empty( $searchfit_webhook_api_key ) ) {
    $searchfit_webhook_api_key = SearchFIT_Webhook::generate_api_key();
    add_option( 'searchfit_webhook_api_key', $searchfit_webhook_api_key );
}

// Get webhook URL.
$searchfit_webhook_url = SearchFIT_Webhook::get_webhook_url();
$searchfit_media_url   = SearchFIT_Webhook::get_media_url();

// Settings values. All persistence flows through the WordPress Settings API
// (registered in searchfit.php::register_settings) so the form below uses
// settings_fields() / options.php — that gives us nonce-protected CSRF, the
// canonical sanitize_callbacks, and the standard "Settings saved" notice.
$searchfit_default_author       = (int) get_option( 'searchfit_default_author', 0 );
$searchfit_default_post_status  = get_option( 'searchfit_default_post_status', 'draft' );
if ( ! in_array( $searchfit_default_post_status, array( 'draft', 'publish', 'pending' ), true ) ) {
    $searchfit_default_post_status = 'draft';
}
$searchfit_default_category     = (int) get_option( 'searchfit_default_category', 0 );
$searchfit_default_tags         = get_option( 'searchfit_default_tags', array() );
if ( ! is_array( $searchfit_default_tags ) ) {
    $searchfit_default_tags = array();
}
$searchfit_default_tags         = array_map( 'intval', $searchfit_default_tags );
$searchfit_allow_embeds         = (bool) get_option( 'searchfit_allow_embeds', false );
$searchfit_strip_duplicate_hero = (bool) get_option( 'searchfit_strip_duplicate_hero', false );

// Dropdown source data.
$searchfit_users      = get_users(
    array(
        'orderby' => 'display_name',
        'order'   => 'ASC',
    )
);
$searchfit_categories = get_categories( array( 'hide_empty' => false ) );
$searchfit_all_tags   = get_tags( array( 'hide_empty' => false ) );
?>

<div class="wrap searchfit-welcome-page">
    <h1 class="searchfit-page-title">
        <?php
        $searchfit_logo_url = plugins_url( 'assets/images/logo.svg', SEARCHFIT_PLUGIN_FILE );
        if ( file_exists( SEARCHFIT_PLUGIN_DIR . 'assets/images/logo.svg' ) ) {
            echo '<img src="' . esc_url( $searchfit_logo_url ) . '" alt="' . esc_attr__( 'SearchFIT Logo', 'searchfit' ) . '" class="searchfit-title-logo" />';
        }
        ?>
        <span><?php esc_html_e( 'SearchFIT', 'searchfit' ); ?></span>
    </h1>

    <!-- Two Cards Grid -->
    <div class="searchfit-cards-grid searchfit-cards-grid-2">
        <!-- API Credentials Card -->
        <div class="searchfit-card-item searchfit-card-api">
            <div class="searchfit-card-shrink">
                <div class="searchfit-icon-wrapper searchfit-icon-emerald">
                    <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="searchfit-icon">
                        <path d="m15.5 7.5 2.3 2.3a1 1 0 0 0 1.4 0l2.1-2.1a1 1 0 0 0 0-1.4L19 4"></path>
                        <path d="m21 2-9.6 9.6"></path>
                        <circle cx="7.5" cy="15.5" r="5.5"></circle>
                    </svg>
                </div>
            </div>
            <div class="searchfit-card-body">
                <div class="searchfit-card-text">
                    <h3 class="searchfit-card-title"><?php esc_html_e( 'API Credentials', 'searchfit' ); ?></h3>
                    <p class="searchfit-card-description"><?php esc_html_e( 'Use these credentials to send articles to your WordPress site.', 'searchfit' ); ?></p>
                </div>

                <!-- API Key Field -->
                <div class="searchfit-credential-field">
                    <label class="searchfit-credential-label" for="searchfit_webhook_api_key"><?php esc_html_e( 'API Key', 'searchfit' ); ?></label>
                    <div class="searchfit-credential-input-wrapper">
                        <input
                            type="text"
                            id="searchfit_webhook_api_key"
                            value="<?php echo esc_attr( $searchfit_webhook_api_key ); ?>"
                            class="searchfit-credential-input"
                            readonly
                        />
                        <button type="button" class="searchfit-credential-copy searchfit-copy-btn" data-copy-target="searchfit_webhook_api_key" title="<?php esc_attr_e( 'Copy API Key', 'searchfit' ); ?>">
                            <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <rect x="9" y="9" width="13" height="13" rx="2" ry="2"></rect>
                                <path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"></path>
                            </svg>
                            <span class="searchfit-copy-feedback"><?php esc_html_e( 'Copied!', 'searchfit' ); ?></span>
                        </button>
                    </div>
                </div>

                <!-- Webhook URL Field -->
                <div class="searchfit-credential-field">
                    <label class="searchfit-credential-label" for="searchfit_webhook_url"><?php esc_html_e( 'Webhook URL', 'searchfit' ); ?></label>
                    <div class="searchfit-credential-input-wrapper">
                        <input
                            type="text"
                            id="searchfit_webhook_url"
                            value="<?php echo esc_url( $searchfit_webhook_url ); ?>"
                            class="searchfit-credential-input"
                            readonly
                        />
                        <button type="button" class="searchfit-credential-copy searchfit-copy-btn" data-copy-target="searchfit_webhook_url" title="<?php esc_attr_e( 'Copy Webhook URL', 'searchfit' ); ?>">
                            <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <rect x="9" y="9" width="13" height="13" rx="2" ry="2"></rect>
                                <path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"></path>
                            </svg>
                            <span class="searchfit-copy-feedback"><?php esc_html_e( 'Copied!', 'searchfit' ); ?></span>
                        </button>
                    </div>
                </div>

                <!-- Media URL Field -->
                <div class="searchfit-credential-field">
                    <label class="searchfit-credential-label" for="searchfit_media_url"><?php esc_html_e( 'Media Upload URL', 'searchfit' ); ?></label>
                    <div class="searchfit-credential-input-wrapper">
                        <input
                            type="text"
                            id="searchfit_media_url"
                            value="<?php echo esc_url( $searchfit_media_url ); ?>"
                            class="searchfit-credential-input"
                            readonly
                        />
                        <button type="button" class="searchfit-credential-copy searchfit-copy-btn" data-copy-target="searchfit_media_url" title="<?php esc_attr_e( 'Copy Media URL', 'searchfit' ); ?>">
                            <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <rect x="9" y="9" width="13" height="13" rx="2" ry="2"></rect>
                                <path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"></path>
                            </svg>
                            <span class="searchfit-copy-feedback"><?php esc_html_e( 'Copied!', 'searchfit' ); ?></span>
                        </button>
                    </div>
                </div>

                <!-- Regenerate Button -->
                <button type="button" id="searchfit-regenerate-api-key" class="searchfit-btn searchfit-btn-primary">
                    <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M21.5 2v6h-6M2.5 22v-6h6M2 11.5a10 10 0 0 1 18.8-4.3M22 12.5a10 10 0 0 1-18.8 4.2"/>
                    </svg>
                    <?php esc_html_e( 'Regenerate API Key', 'searchfit' ); ?>
                </button>

            </div>
        </div>

        <!-- How it Works Card -->
        <div class="searchfit-card-item searchfit-card-docs">
            <div class="searchfit-card-shrink">
                <div class="searchfit-icon-wrapper searchfit-icon-blue">
                    <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="searchfit-icon">
                        <path d="M2 3h6a4 4 0 0 1 4 4v14a3 3 0 0 0-3-3H2z"></path>
                        <path d="M22 3h-6a4 4 0 0 0-4 4v14a3 3 0 0 1 3-3h7z"></path>
                    </svg>
                </div>
            </div>
            <div class="searchfit-card-body">
                <div class="searchfit-card-text">
                    <h3 class="searchfit-card-title"><?php esc_html_e( 'How it Works', 'searchfit' ); ?></h3>
                    <p class="searchfit-card-description"><?php esc_html_e( 'Send articles to your WordPress site programmatically via our REST API.', 'searchfit' ); ?></p>
                </div>

                <ol class="searchfit-steps-list">
                    <li>
                        <span class="searchfit-step-number">1</span>
                        <span class="searchfit-step-text"><?php esc_html_e( 'Copy your API Key and Webhook URL from the credentials card', 'searchfit' ); ?></span>
                    </li>
                    <li>
                        <span class="searchfit-step-number">2</span>
                        <span class="searchfit-step-text"><?php esc_html_e( 'Send a POST request with your article data (title, content, categories)', 'searchfit' ); ?></span>
                    </li>
                    <li>
                        <span class="searchfit-step-number">3</span>
                        <span class="searchfit-step-text"><?php esc_html_e( 'Your article is automatically created as a WordPress post', 'searchfit' ); ?></span>
                    </li>
                </ol>

                <div class="searchfit-card-footer">
                    <button type="button" id="searchfit-api-docs-trigger" class="searchfit-btn searchfit-btn-primary">
                        <?php esc_html_e( 'View API Documentation', 'searchfit' ); ?>
                        <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M5 12h14"></path>
                            <path d="m12 5 7 7-7 7"></path>
                        </svg>
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- Webhook Defaults card. All persistence flows through options.php so we
         get a CSRF nonce from settings_fields() and the canonical
         sanitize_callbacks registered in searchfit.php. -->
    <div class="searchfit-card-item searchfit-card-defaults" style="margin-top: 24px; background: #fff; border: 1px solid #e5e7eb; border-radius: 16px; padding: 28px;">
        <div style="margin-bottom: 20px;">
            <h2 style="font-size: 18px; font-weight: 600; color: #1d2327; margin: 0 0 6px 0;">
                <?php esc_html_e( 'Webhook Defaults', 'searchfit' ); ?>
            </h2>
            <p style="font-size: 13px; color: #646970; margin: 0;">
                <?php esc_html_e( 'These values are applied when an incoming webhook does not supply them. Explicit fields in the request always override these defaults.', 'searchfit' ); ?>
            </p>
        </div>

        <?php settings_errors( 'searchfit_settings' ); ?>

        <form method="post" action="options.php">
            <?php settings_fields( 'searchfit_settings' ); ?>

            <!-- Default post status -->
            <div style="margin-bottom: 20px;">
                <label for="searchfit_default_post_status" style="display: block; font-size: 13px; font-weight: 600; color: #1d2327; margin: 0 0 6px 0;">
                    <?php esc_html_e( 'Default post status', 'searchfit' ); ?>
                </label>
                <select name="searchfit_default_post_status" id="searchfit_default_post_status" style="width: 100%; max-width: 400px; padding: 10px 12px; border: 1px solid #dcdcde; border-radius: 6px; font-size: 14px;">
                    <option value="draft" <?php selected( $searchfit_default_post_status, 'draft' ); ?>><?php esc_html_e( 'Draft (review before publishing)', 'searchfit' ); ?></option>
                    <option value="publish" <?php selected( $searchfit_default_post_status, 'publish' ); ?>><?php esc_html_e( 'Publish immediately', 'searchfit' ); ?></option>
                    <option value="pending" <?php selected( $searchfit_default_post_status, 'pending' ); ?>><?php esc_html_e( 'Pending review', 'searchfit' ); ?></option>
                </select>
                <p style="margin: 6px 0 0; font-size: 12px; color: #646970;"><?php esc_html_e( 'Used when the webhook payload omits the "status" field.', 'searchfit' ); ?></p>
            </div>

            <!-- Default author -->
            <div style="margin-bottom: 20px;">
                <label for="searchfit_default_author" style="display: block; font-size: 13px; font-weight: 600; color: #1d2327; margin: 0 0 6px 0;">
                    <?php esc_html_e( 'Default author', 'searchfit' ); ?>
                </label>
                <select name="searchfit_default_author" id="searchfit_default_author" style="width: 100%; max-width: 400px; padding: 10px 12px; border: 1px solid #dcdcde; border-radius: 6px; font-size: 14px;">
                    <option value="0" <?php selected( $searchfit_default_author, 0 ); ?>><?php esc_html_e( 'Auto-detect (first administrator)', 'searchfit' ); ?></option>
                    <?php foreach ( $searchfit_users as $searchfit_user ) : ?>
                        <option value="<?php echo esc_attr( $searchfit_user->ID ); ?>" <?php selected( $searchfit_default_author, $searchfit_user->ID ); ?>>
                            <?php
                            echo esc_html( $searchfit_user->display_name );
                            echo ' (' . esc_html( $searchfit_user->user_login ) . ')';
                            if ( ! empty( $searchfit_user->roles ) ) {
                                echo ' — ' . esc_html( ucfirst( $searchfit_user->roles[0] ) );
                            }
                            ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <p style="margin: 6px 0 0; font-size: 12px; color: #646970;"><?php esc_html_e( 'Used when the webhook payload omits "author_id".', 'searchfit' ); ?></p>
            </div>

            <!-- Default category -->
            <div style="margin-bottom: 20px;">
                <label for="searchfit_default_category" style="display: block; font-size: 13px; font-weight: 600; color: #1d2327; margin: 0 0 6px 0;">
                    <?php esc_html_e( 'Default category', 'searchfit' ); ?>
                </label>
                <select name="searchfit_default_category" id="searchfit_default_category" style="width: 100%; max-width: 400px; padding: 10px 12px; border: 1px solid #dcdcde; border-radius: 6px; font-size: 14px;">
                    <option value="0" <?php selected( $searchfit_default_category, 0 ); ?>><?php esc_html_e( '— None —', 'searchfit' ); ?></option>
                    <?php foreach ( $searchfit_categories as $searchfit_category ) : ?>
                        <option value="<?php echo esc_attr( $searchfit_category->term_id ); ?>" <?php selected( $searchfit_default_category, $searchfit_category->term_id ); ?>>
                            <?php echo esc_html( $searchfit_category->name ); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <p style="margin: 6px 0 0; font-size: 12px; color: #646970;"><?php esc_html_e( 'Applied to new posts when the webhook payload omits "categories". Has no effect on posts updated via slug.', 'searchfit' ); ?></p>
            </div>

            <!-- Default tags -->
            <div style="margin-bottom: 20px;">
                <label for="searchfit_default_tags" style="display: block; font-size: 13px; font-weight: 600; color: #1d2327; margin: 0 0 6px 0;">
                    <?php esc_html_e( 'Default tags', 'searchfit' ); ?>
                </label>
                <?php if ( empty( $searchfit_all_tags ) ) : ?>
                    <p style="font-size: 13px; color: #646970; margin: 0;"><?php esc_html_e( 'No tags exist yet. Create some under Posts → Tags.', 'searchfit' ); ?></p>
                <?php else : ?>
                    <select name="searchfit_default_tags[]" id="searchfit_default_tags" multiple size="6" style="width: 100%; max-width: 400px; padding: 8px; border: 1px solid #dcdcde; border-radius: 6px; font-size: 14px; min-height: 140px;">
                        <?php foreach ( $searchfit_all_tags as $searchfit_tag ) : ?>
                            <option value="<?php echo esc_attr( $searchfit_tag->term_id ); ?>" <?php selected( in_array( (int) $searchfit_tag->term_id, $searchfit_default_tags, true ) ); ?>>
                                <?php echo esc_html( $searchfit_tag->name ); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <p style="margin: 6px 0 0; font-size: 12px; color: #646970;"><?php esc_html_e( 'Hold Ctrl / Cmd to select multiple. Applied to new posts when the webhook omits "tags".', 'searchfit' ); ?></p>
                <?php endif; ?>
            </div>

            <!-- Embed allowlist toggle -->
            <div style="margin-bottom: 20px; padding: 16px; background: #f9fafb; border-radius: 8px; border: 1px solid #e5e7eb;">
                <label style="display: flex; align-items: flex-start; gap: 10px; cursor: pointer;">
                    <input type="checkbox" name="searchfit_allow_embeds" id="searchfit_allow_embeds" value="1" <?php checked( $searchfit_allow_embeds, true ); ?> style="margin-top: 3px;" />
                    <span>
                        <span style="display: block; font-size: 13px; font-weight: 600; color: #1d2327;"><?php esc_html_e( 'Allow video & audio embeds in webhook content', 'searchfit' ); ?></span>
                        <span style="display: block; margin-top: 4px; font-size: 12px; color: #646970; line-height: 1.5;">
                            <?php esc_html_e( 'When enabled, <iframe> tags in incoming content are kept only if their src host is on the allowlist (YouTube, Vimeo, SoundCloud, Spotify, Loom, TikTok, Apple Podcasts, Dailymotion). All other iframes are stripped. Disabled by default for safety.', 'searchfit' ); ?>
                        </span>
                    </span>
                </label>
            </div>

            <!-- Strip duplicate hero toggle -->
            <div style="margin-bottom: 20px; padding: 16px; background: #f9fafb; border-radius: 8px; border: 1px solid #e5e7eb;">
                <label style="display: flex; align-items: flex-start; gap: 10px; cursor: pointer;">
                    <input type="checkbox" name="searchfit_strip_duplicate_hero" id="searchfit_strip_duplicate_hero" value="1" <?php checked( $searchfit_strip_duplicate_hero, true ); ?> style="margin-top: 3px;" />
                    <span>
                        <span style="display: block; font-size: 13px; font-weight: 600; color: #1d2327;"><?php esc_html_e( 'Strip duplicate hero from body', 'searchfit' ); ?></span>
                        <span style="display: block; margin-top: 4px; font-size: 12px; color: #646970; line-height: 1.5;">
                            <?php esc_html_e( 'When the request supplies a featured image, remove the first <h1> and first <img> from the body content so the hero is not displayed twice.', 'searchfit' ); ?>
                        </span>
                    </span>
                </label>
            </div>

            <?php
            // A plain submit <button> (not WordPress's submit_button(), which
            // emits <input class="button button-primary"> and inherits core's
            // gradient/height styling) so this matches the <button> actions on
            // the other cards exactly.
            ?>
            <button type="submit" name="submit" class="searchfit-btn searchfit-btn-primary">
                <?php esc_html_e( 'Save Defaults', 'searchfit' ); ?>
            </button>
        </form>
    </div>

    <?php
    // Dropdown source data for the importer's author override reuses the same
    // user list gathered above for the Webhook Defaults card.
    ?>
    <!-- Bulk CSV Import panel — the plugin's second ingestion mode. Where the
         webhook accepts an incoming payload as-is, this imports a SearchFIT
         content-export CSV. All work runs through nonce-protected admin-ajax
         handlers (SearchFIT_Importer). -->
    <div class="searchfit-panel searchfit-import-panel">
        <div class="searchfit-panel-head">
            <h2 class="searchfit-panel-title"><?php esc_html_e( 'Bulk Import from CSV', 'searchfit' ); ?></h2>
            <p class="searchfit-panel-subtitle">
                <?php esc_html_e( 'Import a SearchFIT content-export CSV to create posts in bulk. Rows are matched to existing posts by slug, so re-importing updates in place. Your Webhook Defaults (category, tags, author) are applied to newly created posts.', 'searchfit' ); ?>
            </p>
        </div>

        <!-- Status handling -->
        <div class="searchfit-import-field">
            <label class="searchfit-import-label" for="searchfit_import_status"><?php esc_html_e( 'Post status', 'searchfit' ); ?></label>
            <select id="searchfit_import_status" class="searchfit-import-select">
                <option value="csv"><?php esc_html_e( 'Use status from CSV (published / draft / scheduled)', 'searchfit' ); ?></option>
                <option value="draft"><?php esc_html_e( 'Force all to Draft', 'searchfit' ); ?></option>
                <option value="pending"><?php esc_html_e( 'Force all to Pending review', 'searchfit' ); ?></option>
                <option value="publish"><?php esc_html_e( 'Force all to Publish', 'searchfit' ); ?></option>
            </select>
            <p class="searchfit-import-help"><?php esc_html_e( 'When using the CSV status, "scheduled" rows with a future date become scheduled posts.', 'searchfit' ); ?></p>
        </div>

        <!-- Duplicate handling -->
        <div class="searchfit-import-field">
            <label class="searchfit-import-label" for="searchfit_import_duplicates"><?php esc_html_e( 'If a post with the same slug exists', 'searchfit' ); ?></label>
            <select id="searchfit_import_duplicates" class="searchfit-import-select">
                <option value="update"><?php esc_html_e( 'Update the existing post', 'searchfit' ); ?></option>
                <option value="skip"><?php esc_html_e( 'Skip the row', 'searchfit' ); ?></option>
            </select>
        </div>

        <!-- Author override -->
        <div class="searchfit-import-field">
            <label class="searchfit-import-label" for="searchfit_import_author"><?php esc_html_e( 'Author', 'searchfit' ); ?></label>
            <select id="searchfit_import_author" class="searchfit-import-select">
                <option value="0"><?php esc_html_e( 'Use Webhook Defaults author', 'searchfit' ); ?></option>
                <?php foreach ( $searchfit_users as $searchfit_user ) : ?>
                    <option value="<?php echo esc_attr( $searchfit_user->ID ); ?>">
                        <?php
                        echo esc_html( $searchfit_user->display_name );
                        echo ' (' . esc_html( $searchfit_user->user_login ) . ')';
                        ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <!-- Category — populated from the site's own categories, pre-selected to
             the saved Webhook Default. Applied to newly created posts. -->
        <div class="searchfit-import-field">
            <label class="searchfit-import-label" for="searchfit_import_category"><?php esc_html_e( 'Category for imported posts', 'searchfit' ); ?></label>
            <select id="searchfit_import_category" class="searchfit-import-select">
                <option value="0" <?php selected( $searchfit_default_category, 0 ); ?>><?php esc_html_e( '— None —', 'searchfit' ); ?></option>
                <?php foreach ( $searchfit_categories as $searchfit_category ) : ?>
                    <option value="<?php echo esc_attr( $searchfit_category->term_id ); ?>" <?php selected( $searchfit_default_category, $searchfit_category->term_id ); ?>>
                        <?php echo esc_html( $searchfit_category->name ); ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <p class="searchfit-import-help"><?php esc_html_e( 'Defaults to your Webhook Defaults category. Change it here for this import only.', 'searchfit' ); ?></p>
        </div>

        <!-- Tags — populated from the site's own tags, pre-selected to the saved
             Webhook Defaults. -->
        <div class="searchfit-import-field">
            <label class="searchfit-import-label" for="searchfit_import_tags"><?php esc_html_e( 'Tags for imported posts', 'searchfit' ); ?></label>
            <?php if ( empty( $searchfit_all_tags ) ) : ?>
                <p class="searchfit-import-help"><?php esc_html_e( 'No tags exist yet. Create some under Posts → Tags.', 'searchfit' ); ?></p>
            <?php else : ?>
                <select id="searchfit_import_tags" class="searchfit-import-select" multiple size="6" style="min-height: 140px;">
                    <?php foreach ( $searchfit_all_tags as $searchfit_tag ) : ?>
                        <option value="<?php echo esc_attr( $searchfit_tag->term_id ); ?>" <?php selected( in_array( (int) $searchfit_tag->term_id, $searchfit_default_tags, true ) ); ?>>
                            <?php echo esc_html( $searchfit_tag->name ); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <p class="searchfit-import-help"><?php esc_html_e( 'Hold Ctrl / Cmd to select multiple. Defaults to your Webhook Defaults tags.', 'searchfit' ); ?></p>
            <?php endif; ?>
        </div>

        <!-- File dropzone -->
        <div class="searchfit-import-field">
            <label class="searchfit-import-label"><?php esc_html_e( 'CSV file', 'searchfit' ); ?></label>
            <div id="searchfit-dropzone" class="searchfit-dropzone" tabindex="0" role="button" aria-label="<?php esc_attr_e( 'Choose a CSV file', 'searchfit' ); ?>">
                <svg xmlns="http://www.w3.org/2000/svg" width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path>
                    <polyline points="17 8 12 3 7 8"></polyline>
                    <line x1="12" x2="12" y1="3" y2="15"></line>
                </svg>
                <span class="searchfit-dropzone-text"><?php esc_html_e( 'Drop your CSV here or click to browse', 'searchfit' ); ?></span>
                <span id="searchfit-dropzone-filename" class="searchfit-dropzone-filename"></span>
            </div>
            <input type="file" id="searchfit-import-file" accept=".csv,text/csv" style="display:none;" />
        </div>

        <!-- Preview — rendered from the first rows of the dropped CSV so the
             admin can confirm they picked the right file before importing. -->
        <div id="searchfit-import-preview" class="searchfit-import-preview">
            <div class="searchfit-preview-head">
                <span class="searchfit-preview-title"><?php esc_html_e( 'Preview', 'searchfit' ); ?></span>
                <span id="searchfit-preview-count" class="searchfit-preview-count"></span>
            </div>
            <div class="searchfit-preview-scroll">
                <table class="searchfit-preview-table">
                    <thead id="searchfit-preview-head-row"></thead>
                    <tbody id="searchfit-preview-body"></tbody>
                </table>
            </div>
            <p class="searchfit-preview-note"><?php esc_html_e( 'Showing the first few rows only. Check the columns line up before importing.', 'searchfit' ); ?></p>
        </div>

        <div class="searchfit-import-actions">
            <button type="button" id="searchfit-import-start" class="searchfit-btn searchfit-btn-primary" disabled>
                <?php esc_html_e( 'Start Import', 'searchfit' ); ?>
            </button>
        </div>

        <!-- Progress -->
        <div id="searchfit-import-progress" class="searchfit-import-progress">
            <div class="searchfit-progress-track">
                <div id="searchfit-progress-bar" class="searchfit-progress-bar"></div>
            </div>
            <p id="searchfit-progress-status" class="searchfit-progress-status"></p>
        </div>

        <!-- Summary chips -->
        <div id="searchfit-import-summary" class="searchfit-import-summary"></div>

        <!-- Error notice -->
        <div id="searchfit-import-notice" class="searchfit-import-notice error"></div>
    </div>
</div>

<!-- API Documentation Sheet -->
<div id="searchfit-api-docs-sheet" class="searchfit-sheet">
    <div class="searchfit-sheet-backdrop"></div>
    <div class="searchfit-sheet-panel">
        <div class="searchfit-sheet-header">
            <div class="searchfit-sheet-title-group">
                <h2 class="searchfit-sheet-title"><?php esc_html_e( 'API Documentation', 'searchfit' ); ?></h2>
                <p class="searchfit-sheet-subtitle"><?php esc_html_e( 'Learn how to use the SearchFIT webhook API', 'searchfit' ); ?></p>
            </div>
            <button type="button" class="searchfit-sheet-close" aria-label="<?php esc_attr_e( 'Close', 'searchfit' ); ?>">
                <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M18 6 6 18"></path>
                    <path d="m6 6 12 12"></path>
                </svg>
            </button>
        </div>

        <div class="searchfit-sheet-content">
            <div class="searchfit-api-docs">
                <!-- Quick Start -->
                <div class="searchfit-api-doc-section">
                    <h3>
                        <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <polygon points="13 2 3 14 12 14 11 22 21 10 12 10 13 2"></polygon>
                        </svg>
                        <?php esc_html_e( 'Quick Start', 'searchfit' ); ?>
                    </h3>
                    <p class="searchfit-doc-intro"><?php esc_html_e( 'Send a POST request to create articles programmatically. Perfect for automated content workflows.', 'searchfit' ); ?></p>

                    <div class="searchfit-code-block searchfit-code-block-dark">
<pre>curl -X POST "<?php echo esc_url( $searchfit_webhook_url ); ?>" \
  -H "Content-Type: application/json" \
  -H "X-API-Key: YOUR_API_KEY" \
  -d '{
    "title": "My New Article",
    "content": "&lt;p&gt;Content here...&lt;/p&gt;",
    "status": "draft"
  }'</pre>
                    </div>

                    <p class="searchfit-doc-note">
                        <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <circle cx="12" cy="12" r="10"></circle>
                            <path d="M12 16v-4"></path>
                            <path d="M12 8h.01"></path>
                        </svg>
                        <?php esc_html_e( 'Prefer a one-time bulk load? Close this panel and use the "Bulk Import from CSV" section on this page to import a SearchFIT content-export CSV — no code required.', 'searchfit' ); ?>
                    </p>
                </div>

                <!-- Endpoints -->
                <div class="searchfit-api-doc-section">
                    <h3>
                        <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M15 7h2a5 5 0 0 1 0 10h-2m-6 0H7A5 5 0 0 1 7 7h2"></path>
                            <line x1="8" x2="16" y1="12" y2="12"></line>
                        </svg>
                        <?php esc_html_e( 'Endpoints', 'searchfit' ); ?>
                    </h3>

                    <div class="searchfit-endpoint-cards">
                        <div class="searchfit-endpoint-card">
                            <div class="searchfit-endpoint-method get">GET</div>
                            <div class="searchfit-endpoint-info">
                                <code class="searchfit-endpoint-path">/wp-json/searchfit/v1/articles</code>
                                <span class="searchfit-endpoint-desc"><?php esc_html_e( 'List all articles', 'searchfit' ); ?></span>
                            </div>
                        </div>
                        <div class="searchfit-endpoint-card">
                            <div class="searchfit-endpoint-method get">GET</div>
                            <div class="searchfit-endpoint-info">
                                <code class="searchfit-endpoint-path">/wp-json/searchfit/v1/articles/{id}</code>
                                <span class="searchfit-endpoint-desc"><?php esc_html_e( 'Get single article', 'searchfit' ); ?></span>
                            </div>
                        </div>
                        <div class="searchfit-endpoint-card">
                            <div class="searchfit-endpoint-method post">POST</div>
                            <div class="searchfit-endpoint-info">
                                <code class="searchfit-endpoint-path">/wp-json/searchfit/v1/articles</code>
                                <span class="searchfit-endpoint-desc"><?php esc_html_e( 'Create a new article', 'searchfit' ); ?></span>
                            </div>
                        </div>
                        <div class="searchfit-endpoint-card">
                            <div class="searchfit-endpoint-method post">POST</div>
                            <div class="searchfit-endpoint-info">
                                <code class="searchfit-endpoint-path">/wp-json/searchfit/v1/articles/{id}</code>
                                <span class="searchfit-endpoint-desc"><?php esc_html_e( 'Update an article', 'searchfit' ); ?></span>
                            </div>
                        </div>
                        <div class="searchfit-endpoint-card">
                            <div class="searchfit-endpoint-method post">POST</div>
                            <div class="searchfit-endpoint-info">
                                <code class="searchfit-endpoint-path">/wp-json/searchfit/v1/media</code>
                                <span class="searchfit-endpoint-desc"><?php esc_html_e( 'Upload media file', 'searchfit' ); ?></span>
                            </div>
                        </div>
                        <div class="searchfit-endpoint-card">
                            <div class="searchfit-endpoint-method get">GET</div>
                            <div class="searchfit-endpoint-info">
                                <code class="searchfit-endpoint-path">/wp-json/searchfit/v1/health</code>
                                <span class="searchfit-endpoint-desc"><?php esc_html_e( 'Check API status', 'searchfit' ); ?></span>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Authentication -->
                <div class="searchfit-api-doc-section">
                    <h3>
                        <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <rect width="18" height="11" x="3" y="11" rx="2" ry="2"></rect>
                            <path d="M7 11V7a5 5 0 0 1 10 0v4"></path>
                        </svg>
                        <?php esc_html_e( 'Authentication', 'searchfit' ); ?>
                    </h3>
                    <p><?php esc_html_e( 'Include your API key in the request header:', 'searchfit' ); ?></p>

                    <div class="searchfit-code-block">
<pre>X-API-Key: <?php echo esc_html( $searchfit_webhook_api_key ); ?></pre>
                    </div>

                    <p class="searchfit-doc-note">
                        <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <circle cx="12" cy="12" r="10"></circle>
                            <path d="M12 16v-4"></path>
                            <path d="M12 8h.01"></path>
                        </svg>
                        <?php esc_html_e( 'You can also use Bearer token:', 'searchfit' ); ?>
                        <code>Authorization: Bearer YOUR_API_KEY</code>
                    </p>
                </div>

                <!-- Request Parameters -->
                <div class="searchfit-api-doc-section">
                    <h3>
                        <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M14.5 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V7.5L14.5 2z"></path>
                            <polyline points="14 2 14 8 20 8"></polyline>
                            <line x1="16" x2="8" y1="13" y2="13"></line>
                            <line x1="16" x2="8" y1="17" y2="17"></line>
                            <line x1="10" x2="8" y1="9" y2="9"></line>
                        </svg>
                        <?php esc_html_e( 'Request Parameters', 'searchfit' ); ?>
                    </h3>

                    <div class="searchfit-params-list">
                        <div class="searchfit-param-item">
                            <div class="searchfit-param-header">
                                <code class="searchfit-param-name">title</code>
                                <span class="searchfit-param-type">string</span>
                                <span class="searchfit-param-required"><?php esc_html_e( 'required', 'searchfit' ); ?></span>
                            </div>
                            <p class="searchfit-param-desc"><?php esc_html_e( 'The article title', 'searchfit' ); ?></p>
                        </div>

                        <div class="searchfit-param-item">
                            <div class="searchfit-param-header">
                                <code class="searchfit-param-name">slug</code>
                                <span class="searchfit-param-type">string</span>
                                <span class="searchfit-param-optional"><?php esc_html_e( 'optional', 'searchfit' ); ?></span>
                            </div>
                            <p class="searchfit-param-desc"><?php esc_html_e( 'Post slug. If a post with this slug already exists, it is updated instead of duplicated (idempotent re-publish).', 'searchfit' ); ?></p>
                        </div>

                        <div class="searchfit-param-item">
                            <div class="searchfit-param-header">
                                <code class="searchfit-param-name">content</code>
                                <span class="searchfit-param-type">string</span>
                                <span class="searchfit-param-required"><?php esc_html_e( 'required', 'searchfit' ); ?></span>
                            </div>
                            <p class="searchfit-param-desc"><?php esc_html_e( 'The article content (HTML allowed). Iframes are stripped unless embeds are enabled in settings.', 'searchfit' ); ?></p>
                        </div>

                        <div class="searchfit-param-item">
                            <div class="searchfit-param-header">
                                <code class="searchfit-param-name">status</code>
                                <span class="searchfit-param-type">string</span>
                                <span class="searchfit-param-optional"><?php esc_html_e( 'optional', 'searchfit' ); ?></span>
                            </div>
                            <p class="searchfit-param-desc"><?php esc_html_e( 'Post status: draft, publish, or pending', 'searchfit' ); ?> <code class="searchfit-param-default">default: draft</code></p>
                        </div>

                        <div class="searchfit-param-item">
                            <div class="searchfit-param-header">
                                <code class="searchfit-param-name">excerpt</code>
                                <span class="searchfit-param-type">string</span>
                                <span class="searchfit-param-optional"><?php esc_html_e( 'optional', 'searchfit' ); ?></span>
                            </div>
                            <p class="searchfit-param-desc"><?php esc_html_e( 'Article excerpt/summary', 'searchfit' ); ?></p>
                        </div>

                        <div class="searchfit-param-item">
                            <div class="searchfit-param-header">
                                <code class="searchfit-param-name">meta_description</code>
                                <span class="searchfit-param-type">string</span>
                                <span class="searchfit-param-optional"><?php esc_html_e( 'optional', 'searchfit' ); ?></span>
                            </div>
                            <p class="searchfit-param-desc"><?php esc_html_e( 'SEO meta description. Synced to Yoast SEO, Rank Math, SEOPress, and AIOSEO.', 'searchfit' ); ?></p>
                        </div>

                        <div class="searchfit-param-item">
                            <div class="searchfit-param-header">
                                <code class="searchfit-param-name">keywords</code>
                                <span class="searchfit-param-type">string</span>
                                <span class="searchfit-param-optional"><?php esc_html_e( 'optional', 'searchfit' ); ?></span>
                            </div>
                            <p class="searchfit-param-desc"><?php esc_html_e( 'SEO focus keyword(s). Synced to all installed SEO plugins.', 'searchfit' ); ?></p>
                        </div>

                        <div class="searchfit-param-item">
                            <div class="searchfit-param-header">
                                <code class="searchfit-param-name">language</code>
                                <span class="searchfit-param-type">string</span>
                                <span class="searchfit-param-optional"><?php esc_html_e( 'optional', 'searchfit' ); ?></span>
                            </div>
                            <p class="searchfit-param-desc"><?php esc_html_e( 'Language code (e.g. en, fr, de). Applied via Polylang or WPML if installed.', 'searchfit' ); ?></p>
                        </div>

                        <div class="searchfit-param-item">
                            <div class="searchfit-param-header">
                                <code class="searchfit-param-name">categories</code>
                                <span class="searchfit-param-type">array</span>
                                <span class="searchfit-param-optional"><?php esc_html_e( 'optional', 'searchfit' ); ?></span>
                            </div>
                            <p class="searchfit-param-desc"><?php esc_html_e( 'Category names or IDs. Missing categories are created automatically.', 'searchfit' ); ?></p>
                        </div>

                        <div class="searchfit-param-item">
                            <div class="searchfit-param-header">
                                <code class="searchfit-param-name">tags</code>
                                <span class="searchfit-param-type">array</span>
                                <span class="searchfit-param-optional"><?php esc_html_e( 'optional', 'searchfit' ); ?></span>
                            </div>
                            <p class="searchfit-param-desc"><?php esc_html_e( 'Tag names to assign.', 'searchfit' ); ?></p>
                        </div>

                        <div class="searchfit-param-item">
                            <div class="searchfit-param-header">
                                <code class="searchfit-param-name">featured_image_url</code>
                                <span class="searchfit-param-type">string</span>
                                <span class="searchfit-param-optional"><?php esc_html_e( 'optional', 'searchfit' ); ?></span>
                            </div>
                            <p class="searchfit-param-desc"><?php esc_html_e( 'URL of the featured image. Private/loopback IPs are rejected.', 'searchfit' ); ?></p>
                        </div>

                        <div class="searchfit-param-item">
                            <div class="searchfit-param-header">
                                <code class="searchfit-param-name">featured_image</code>
                                <span class="searchfit-param-type">object</span>
                                <span class="searchfit-param-optional"><?php esc_html_e( 'optional', 'searchfit' ); ?></span>
                            </div>
                            <p class="searchfit-param-desc"><?php esc_html_e( 'Featured image with metadata: { url, alt, caption, title, description } — or { attachment_id } to reuse an existing media item.', 'searchfit' ); ?></p>
                        </div>

                        <div class="searchfit-param-item">
                            <div class="searchfit-param-header">
                                <code class="searchfit-param-name">images</code>
                                <span class="searchfit-param-type">array</span>
                                <span class="searchfit-param-optional"><?php esc_html_e( 'optional', 'searchfit' ); ?></span>
                            </div>
                            <p class="searchfit-param-desc"><?php esc_html_e( 'Inline content images. Each item: { placeholder, url, alt, caption, title, align, size }. Placeholders in content are replaced with rendered <figure> blocks.', 'searchfit' ); ?></p>
                        </div>

                        <div class="searchfit-param-item">
                            <div class="searchfit-param-header">
                                <code class="searchfit-param-name">author_id</code>
                                <span class="searchfit-param-type">integer</span>
                                <span class="searchfit-param-optional"><?php esc_html_e( 'optional', 'searchfit' ); ?></span>
                            </div>
                            <p class="searchfit-param-desc"><?php esc_html_e( 'WordPress user ID to assign as author.', 'searchfit' ); ?></p>
                        </div>

                        <div class="searchfit-param-item">
                            <div class="searchfit-param-header">
                                <code class="searchfit-param-name">meta</code>
                                <span class="searchfit-param-type">object</span>
                                <span class="searchfit-param-optional"><?php esc_html_e( 'optional', 'searchfit' ); ?></span>
                            </div>
                            <p class="searchfit-param-desc"><?php esc_html_e( 'Custom meta fields. Underscore-prefixed keys (e.g. _edit_lock, _thumbnail_id) are rejected; non-prefixed keys are stored as searchfit_<key>.', 'searchfit' ); ?></p>
                        </div>
                    </div>
                </div>

                <!-- Response -->
                <div class="searchfit-api-doc-section">
                    <h3>
                        <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <polyline points="9 11 12 14 22 4"></polyline>
                            <path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11"></path>
                        </svg>
                        <?php esc_html_e( 'Success Response', 'searchfit' ); ?>
                    </h3>

                    <div class="searchfit-response-badge success">201 Created</div>

                    <div class="searchfit-code-block">
<pre>{
  "success": true,
  "message": "Article created successfully.",
  "post_id": 123,
  "post_url": "https://yoursite.com/article-slug/",
  "edit_url": "https://yoursite.com/wp-admin/post.php?post=123&action=edit",
  "status": "draft"
}</pre>
                    </div>
                </div>

                <!-- Full Examples -->
                <div class="searchfit-api-doc-section">
                    <h3>
                        <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <polyline points="16 18 22 12 16 6"></polyline>
                            <polyline points="8 6 2 12 8 18"></polyline>
                        </svg>
                        <?php esc_html_e( 'Full Examples', 'searchfit' ); ?>
                    </h3>

                    <div style="margin-bottom: 24px;">
                        <h4 style="font-size: 13px; font-weight: 600; color: #1d2327; margin: 0 0 8px 0;">
                            <?php esc_html_e( 'List Articles (GET)', 'searchfit' ); ?>
                        </h4>
                        <div class="searchfit-code-block searchfit-code-block-dark">
<pre>curl "<?php echo esc_url( $searchfit_webhook_url ); ?>?per_page=20&status=publish" \
  -H "X-API-Key: <?php echo esc_html( $searchfit_webhook_api_key ); ?>"</pre>
                        </div>
                    </div>

                    <div style="margin-bottom: 24px;">
                        <h4 style="font-size: 13px; font-weight: 600; color: #1d2327; margin: 0 0 8px 0;">
                            <?php esc_html_e( 'Get Single Article (GET)', 'searchfit' ); ?>
                        </h4>
                        <div class="searchfit-code-block searchfit-code-block-dark">
<pre>curl "<?php echo esc_url( $searchfit_webhook_url ); ?>/123" \
  -H "X-API-Key: <?php echo esc_html( $searchfit_webhook_api_key ); ?>"</pre>
                        </div>
                    </div>

                    <div style="margin-bottom: 24px;">
                        <h4 style="font-size: 13px; font-weight: 600; color: #1d2327; margin: 0 0 8px 0;">
                            <?php esc_html_e( 'Create Article (POST)', 'searchfit' ); ?>
                        </h4>
                        <div class="searchfit-code-block searchfit-code-block-dark">
<pre>curl -X POST "<?php echo esc_url( $searchfit_webhook_url ); ?>" \
  -H "Content-Type: application/json" \
  -H "X-API-Key: <?php echo esc_html( $searchfit_webhook_api_key ); ?>" \
  -d '{
    "title": "10 Tips for Better SEO",
    "slug": "10-tips-for-better-seo",
    "content": "&lt;p&gt;Your article content...&lt;/p&gt;",
    "status": "draft",
    "excerpt": "Learn the top SEO strategies",
    "meta_description": "Practical, evergreen SEO tips for 2026.",
    "keywords": "seo tips",
    "categories": ["Marketing", "SEO"],
    "tags": ["seo", "marketing", "tips"],
    "featured_image_url": "https://example.com/seo-tips-image.jpg"
  }'</pre>
                        </div>
                    </div>

                    <div style="margin-bottom: 24px;">
                        <h4 style="font-size: 13px; font-weight: 600; color: #1d2327; margin: 0 0 8px 0;">
                            <?php esc_html_e( 'Upsert by Slug (POST)', 'searchfit' ); ?>
                        </h4>
                        <p style="font-size: 12px; color: #646970; margin: 0 0 8px 0;"><?php esc_html_e( 'Resending the same slug updates the existing post in place — safe to retry. Existing status and author are preserved unless explicitly overridden.', 'searchfit' ); ?></p>
                        <div class="searchfit-code-block searchfit-code-block-dark">
<pre>curl -X POST "<?php echo esc_url( $searchfit_webhook_url ); ?>" \
  -H "Content-Type: application/json" \
  -H "X-API-Key: <?php echo esc_html( $searchfit_webhook_api_key ); ?>" \
  -d '{
    "title": "10 Tips for Better SEO (revised)",
    "slug": "10-tips-for-better-seo",
    "content": "&lt;p&gt;Updated content...&lt;/p&gt;"
  }'</pre>
                        </div>
                    </div>

                    <div style="margin-bottom: 24px;">
                        <h4 style="font-size: 13px; font-weight: 600; color: #1d2327; margin: 0 0 8px 0;">
                            <?php esc_html_e( 'Update Article by ID (POST)', 'searchfit' ); ?>
                        </h4>
                        <div class="searchfit-code-block searchfit-code-block-dark">
<pre>curl -X POST "<?php echo esc_url( $searchfit_webhook_url ); ?>/123" \
  -H "Content-Type: application/json" \
  -H "X-API-Key: <?php echo esc_html( $searchfit_webhook_api_key ); ?>" \
  -d '{
    "title": "Updated Article Title",
    "status": "publish"
  }'</pre>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
