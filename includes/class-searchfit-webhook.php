<?php
/**
 * SearchFIT Webhook Handler Class
 *
 * Handles incoming webhook requests for article submissions.
 *
 * @package SearchFIT
 * @since   1.0.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Class SearchFIT_Webhook
 *
 * @since 1.0.0
 */
class SearchFIT_Webhook {

    /**
     * REST API namespace.
     *
     * @var string
     */
    const API_NAMESPACE = 'searchfit/v1';

    /**
     * Instance of this class.
     *
     * @var SearchFIT_Webhook
     */
    private static $instance = null;

    /**
     * Get instance of this class.
     *
     * @return SearchFIT_Webhook
     */
    public static function get_instance() {
        if ( null === self::$instance ) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    /**
     * Constructor.
     */
    private function __construct() {
        add_action( 'rest_api_init', array( $this, 'register_routes' ) );
        add_action( 'wp_head', array( $this, 'emit_jsonld_in_head' ), 20 );
    }

    /**
     * Register REST API routes.
     *
     * All routes use permission_callback => __return_true so authentication
     * happens inside the handler instead of via WP's REST permission layer.
     * Returning WP_Error from permission_callback triggers rest_authentication_errors,
     * which security plugins (Wordfence, Sucuri) treat as failed login attempts and
     * may use to lock out the calling IP. Validating inside the handler returns a
     * normal JSON response that doesn't trip those signals.
     */
    public function register_routes() {
        // Create article.
        register_rest_route(
            self::API_NAMESPACE,
            '/articles',
            array(
                'methods'             => 'POST',
                'callback'            => array( $this, 'handle_article_submission' ),
                'permission_callback' => '__return_true',
                'args'                => $this->get_article_args(),
            )
        );

        // List articles.
        register_rest_route(
            self::API_NAMESPACE,
            '/articles',
            array(
                'methods'             => 'GET',
                'callback'            => array( $this, 'handle_article_list' ),
                'permission_callback' => '__return_true',
                'args'                => $this->get_article_list_args(),
            )
        );

        // Get single article.
        register_rest_route(
            self::API_NAMESPACE,
            '/articles/(?P<post_id>\d+)',
            array(
                'methods'             => 'GET',
                'callback'            => array( $this, 'handle_article_get' ),
                'permission_callback' => '__return_true',
            )
        );

        // Update article. POST instead of PUT/PATCH because many WAFs and shared
        // hosts (Cloudflare managed rules, ModSecurity CRS, WP Engine, Kinsta)
        // block non-GET/POST/HEAD methods to PHP outright.
        register_rest_route(
            self::API_NAMESPACE,
            '/articles/(?P<post_id>\d+)',
            array(
                'methods'             => 'POST',
                'callback'            => array( $this, 'handle_article_update' ),
                'permission_callback' => '__return_true',
                'args'                => $this->get_article_update_args(),
            )
        );

        // Upload media.
        register_rest_route(
            self::API_NAMESPACE,
            '/media',
            array(
                'methods'             => 'POST',
                'callback'            => array( $this, 'handle_media_upload' ),
                'permission_callback' => '__return_true',
                'args'                => $this->get_media_args(),
            )
        );

        // Health check. Public so external uptime monitors don't repeatedly hit
        // 401 (which WAFs treat as probing).
        register_rest_route(
            self::API_NAMESPACE,
            '/health',
            array(
                'methods'             => 'GET',
                'callback'            => array( $this, 'health_check' ),
                'permission_callback' => '__return_true',
            )
        );
    }

    /**
     * Get article endpoint arguments.
     *
     * @return array
     */
    private function get_article_args() {
        return array(
            'title'              => array(
                'required'          => true,
                'type'              => 'string',
                'sanitize_callback' => 'sanitize_text_field',
                'description'       => __( 'The article title.', 'searchfit' ),
            ),
            'slug'               => array(
                'required'          => false,
                'type'              => 'string',
                'sanitize_callback' => 'sanitize_title',
                'description'       => __( 'Optional slug. If a post with this slug already exists, it is updated instead of duplicated (idempotent re-publish).', 'searchfit' ),
            ),
            'content'            => array(
                'required'    => true,
                'type'        => 'string',
                // No sanitize_callback: the handler runs JSON-LD extraction on
                // the raw payload first (wp_kses_post would strip <script> tags
                // before we get a chance to validate and store them), then
                // KSES + iframe enforcement, then HTML normalization. See
                // handle_article_submission().
                'description' => __( 'The article content (HTML allowed; iframes restricted to embed allowlist when embeds are enabled).', 'searchfit' ),
            ),
            'status'             => array(
                'required'          => false,
                'type'              => 'string',
                // No 'default' here: REST would fill it in for every request,
                // hiding the fact that the caller omitted it. That forced
                // upserts of live posts back to draft and made the "Default
                // post status" setting a no-op. See handle_article_submission().
                'enum'              => array( 'draft', 'publish', 'pending' ),
                'sanitize_callback' => 'sanitize_text_field',
                'validate_callback' => array( $this, 'validate_status_param' ),
                'description'       => __( 'The post status. When omitted: an existing post keeps its status, a new post uses the default from the plugin settings.', 'searchfit' ),
            ),
            'excerpt'            => array(
                'required'          => false,
                'type'              => 'string',
                'sanitize_callback' => 'sanitize_textarea_field',
                'description'       => __( 'The article excerpt.', 'searchfit' ),
            ),
            'meta_description'   => array(
                'required'          => false,
                'type'              => 'string',
                'sanitize_callback' => 'sanitize_textarea_field',
                'description'       => __( 'SEO meta description (synced to Yoast / Rank Math / SEOPress / AIOSEO).', 'searchfit' ),
            ),
            'keywords'           => array(
                'required'          => false,
                'type'              => 'string',
                'sanitize_callback' => 'sanitize_text_field',
                'description'       => __( 'SEO focus keyword (synced to installed SEO plugins).', 'searchfit' ),
            ),
            'language'           => array(
                'required'          => false,
                'type'              => 'string',
                'sanitize_callback' => 'sanitize_text_field',
                'description'       => __( 'Language code (e.g. en, fr, de). Applied via Polylang/WPML when installed.', 'searchfit' ),
            ),
            'author_id'          => array(
                'required'          => false,
                'type'              => 'integer',
                'sanitize_callback' => 'absint',
                'description'       => __( 'The author user ID.', 'searchfit' ),
            ),
            'categories'         => array(
                'required'    => false,
                'type'        => 'array',
                'items'       => array( 'type' => 'string' ),
                'description' => __( 'Array of category names or IDs.', 'searchfit' ),
            ),
            'tags'               => array(
                'required'    => false,
                'type'        => 'array',
                'items'       => array( 'type' => 'string' ),
                'description' => __( 'Array of tag names.', 'searchfit' ),
            ),
            'featured_image_url' => array(
                'required'          => false,
                'type'              => 'string',
                'sanitize_callback' => 'esc_url_raw',
                'description'       => __( 'URL of the featured image.', 'searchfit' ),
            ),
            'featured_image'     => array(
                'required'    => false,
                'type'        => 'object',
                'description' => __( 'Featured image with metadata.', 'searchfit' ),
            ),
            'images'             => array(
                'required'    => false,
                'type'        => 'array',
                'description' => __( 'Array of content images.', 'searchfit' ),
            ),
            'meta'               => array(
                'required'    => false,
                'type'        => 'object',
                'description' => __( 'Custom meta fields. Underscore-prefixed keys hit a denylist of WP-internal fields and are rejected.', 'searchfit' ),
            ),
        );
    }

    /**
     * Validate the `status` argument.
     *
     * WordPress does not enforce `enum` on args that define their own
     * sanitize_callback, so without this any string reached wp_insert_post().
     * `private` and `future` are not advertised but have always worked, so they
     * stay accepted. Empty values mean "not supplied".
     *
     * @param mixed $value Raw value.
     * @return true|WP_Error
     */
    public function validate_status_param( $value ) {
        if ( null === $value || '' === $value ) {
            return true;
        }
        if ( is_string( $value ) && in_array( trim( $value ), array( 'draft', 'publish', 'pending', 'private', 'future' ), true ) ) {
            return true;
        }
        return new WP_Error(
            'rest_invalid_param',
            __( 'Invalid status. Use draft, publish, or pending.', 'searchfit' ),
            array( 'status' => 400 )
        );
    }

    /**
     * Get article list endpoint arguments.
     *
     * @return array
     */
    private function get_article_list_args() {
        return array(
            'per_page' => array(
                'required'          => false,
                'type'              => 'integer',
                'default'           => 10,
                'minimum'           => 1,
                'maximum'           => 100,
                'sanitize_callback' => 'absint',
                'description'       => __( 'Number of articles per page (max 100).', 'searchfit' ),
            ),
            'page'     => array(
                'required'          => false,
                'type'              => 'integer',
                'default'           => 1,
                'minimum'           => 1,
                'sanitize_callback' => 'absint',
                'description'       => __( 'Page number.', 'searchfit' ),
            ),
            'status'   => array(
                'required'          => false,
                'type'              => 'string',
                'default'           => 'any',
                'enum'              => array( 'draft', 'publish', 'pending', 'any' ),
                'sanitize_callback' => 'sanitize_text_field',
                'description'       => __( 'Filter by post status.', 'searchfit' ),
            ),
            'author'   => array(
                'required'          => false,
                'type'              => 'integer',
                'sanitize_callback' => 'absint',
                'description'       => __( 'Filter by author ID.', 'searchfit' ),
            ),
            'search'   => array(
                'required'          => false,
                'type'              => 'string',
                'sanitize_callback' => 'sanitize_text_field',
                'description'       => __( 'Search term.', 'searchfit' ),
            ),
            'orderby'  => array(
                'required'          => false,
                'type'              => 'string',
                'default'           => 'date',
                'enum'              => array( 'date', 'modified', 'title', 'author' ),
                'sanitize_callback' => 'sanitize_text_field',
                'description'       => __( 'Sort by field.', 'searchfit' ),
            ),
            'order'    => array(
                'required'          => false,
                'type'              => 'string',
                'default'           => 'DESC',
                'enum'              => array( 'ASC', 'DESC' ),
                'sanitize_callback' => 'sanitize_text_field',
                'description'       => __( 'Sort order.', 'searchfit' ),
            ),
        );
    }

    /**
     * Get article update endpoint arguments.
     *
     * @return array
     */
    private function get_article_update_args() {
        return array(
            'post_id'            => array(
                'required'          => true,
                'type'              => 'integer',
                'sanitize_callback' => 'absint',
                'description'       => __( 'The post ID to update.', 'searchfit' ),
            ),
            'title'              => array(
                'required'          => false,
                'type'              => 'string',
                'sanitize_callback' => 'sanitize_text_field',
                'description'       => __( 'The article title.', 'searchfit' ),
            ),
            'slug'               => array(
                'required'          => false,
                'type'              => 'string',
                'sanitize_callback' => 'sanitize_title',
                'description'       => __( 'Optional new slug for the post.', 'searchfit' ),
            ),
            'content'            => array(
                'required'    => false,
                'type'        => 'string',
                // No sanitize_callback — see handle_article_update().
                'description' => __( 'The article content (HTML allowed; iframes restricted to embed allowlist when embeds are enabled).', 'searchfit' ),
            ),
            'status'             => array(
                'required'          => false,
                'type'              => 'string',
                'enum'              => array( 'draft', 'publish', 'pending' ),
                'sanitize_callback' => 'sanitize_text_field',
                'validate_callback' => array( $this, 'validate_status_param' ),
                'description'       => __( 'The post status (preserves existing if not provided).', 'searchfit' ),
            ),
            'excerpt'            => array(
                'required'          => false,
                'type'              => 'string',
                'sanitize_callback' => 'sanitize_textarea_field',
                'description'       => __( 'The article excerpt.', 'searchfit' ),
            ),
            'meta_description'   => array(
                'required'          => false,
                'type'              => 'string',
                'sanitize_callback' => 'sanitize_textarea_field',
                'description'       => __( 'SEO meta description (synced to Yoast / Rank Math / SEOPress / AIOSEO).', 'searchfit' ),
            ),
            'keywords'           => array(
                'required'          => false,
                'type'              => 'string',
                'sanitize_callback' => 'sanitize_text_field',
                'description'       => __( 'SEO focus keyword (synced to installed SEO plugins).', 'searchfit' ),
            ),
            'language'           => array(
                'required'          => false,
                'type'              => 'string',
                'sanitize_callback' => 'sanitize_text_field',
                'description'       => __( 'Language code (e.g. en, fr, de). Applied via Polylang/WPML when installed.', 'searchfit' ),
            ),
            'author_id'          => array(
                'required'          => false,
                'type'              => 'integer',
                'sanitize_callback' => 'absint',
                'description'       => __( 'The author user ID.', 'searchfit' ),
            ),
            'categories'         => array(
                'required'    => false,
                'type'        => 'array',
                'items'       => array( 'type' => 'string' ),
                'description' => __( 'Array of category names or IDs.', 'searchfit' ),
            ),
            'tags'               => array(
                'required'    => false,
                'type'        => 'array',
                'items'       => array( 'type' => 'string' ),
                'description' => __( 'Array of tag names.', 'searchfit' ),
            ),
            'featured_image_url' => array(
                'required'          => false,
                'type'              => 'string',
                'sanitize_callback' => 'esc_url_raw',
                'description'       => __( 'URL of the featured image.', 'searchfit' ),
            ),
            'featured_image'     => array(
                'required'    => false,
                'type'        => 'object',
                'description' => __( 'Featured image with metadata.', 'searchfit' ),
            ),
            'images'             => array(
                'required'    => false,
                'type'        => 'array',
                'description' => __( 'Array of content images.', 'searchfit' ),
            ),
            'meta'               => array(
                'required'    => false,
                'type'        => 'object',
                'description' => __( 'Custom meta fields. Underscore-prefixed keys hit a denylist of WP-internal fields and are rejected.', 'searchfit' ),
            ),
        );
    }

    /**
     * Get media endpoint arguments.
     *
     * @return array
     */
    private function get_media_args() {
        return array(
            'file_url'    => array(
                'required'          => true,
                'type'              => 'string',
                'sanitize_callback' => 'esc_url_raw',
                'description'       => __( 'URL of the file to upload.', 'searchfit' ),
            ),
            'title'       => array(
                'required'          => false,
                'type'              => 'string',
                'sanitize_callback' => 'sanitize_text_field',
                'description'       => __( 'Media title.', 'searchfit' ),
            ),
            'alt'         => array(
                'required'          => false,
                'type'              => 'string',
                'sanitize_callback' => 'sanitize_text_field',
                'description'       => __( 'Image alt text.', 'searchfit' ),
            ),
            'caption'     => array(
                'required'          => false,
                'type'              => 'string',
                'sanitize_callback' => 'sanitize_textarea_field',
                'description'       => __( 'Media caption.', 'searchfit' ),
            ),
            'description' => array(
                'required'          => false,
                'type'              => 'string',
                'sanitize_callback' => 'sanitize_textarea_field',
                'description'       => __( 'Media description.', 'searchfit' ),
            ),
            'author_id'   => array(
                'required'          => false,
                'type'              => 'integer',
                'sanitize_callback' => 'absint',
                'description'       => __( 'Author user ID for the media.', 'searchfit' ),
            ),
        );
    }

    /**
     * Extract the API key from the request.
     *
     * Checks (in order): X-API-Key, X-SearchFIT-API-Key, Authorization: Bearer.
     * X-API-Key is the de-facto standard and is least likely to be stripped by
     * upstream proxies/CDNs.
     *
     * @param WP_REST_Request $request The request object.
     * @return string
     */
    private function extract_api_key( $request ) {
        $api_key = $request->get_header( 'X-API-Key' );

        if ( empty( $api_key ) ) {
            $api_key = $request->get_header( 'X-SearchFIT-API-Key' );
        }

        if ( empty( $api_key ) ) {
            $auth_header = $request->get_header( 'Authorization' );
            if ( $auth_header && 0 === stripos( $auth_header, 'Bearer ' ) ) {
                $api_key = trim( substr( $auth_header, 7 ) );
            }
        }

        return is_string( $api_key ) ? trim( $api_key ) : '';
    }

    /**
     * Validate the API key from the request.
     *
     * Returns null on success, or a WP_REST_Response with a JSON error body
     * on failure. Handlers should call this first and short-circuit on a
     * non-null return value. We return WP_REST_Response (not WP_Error) so the
     * response goes out as a regular JSON body instead of triggering WP's
     * rest_authentication_errors filter.
     *
     * @param WP_REST_Request $request The request object.
     * @return WP_REST_Response|null
     */
    private function check_api_key( $request ) {
        $api_key = $this->extract_api_key( $request );

        if ( '' === $api_key ) {
            return new WP_REST_Response(
                array(
                    'success' => false,
                    'error'   => 'missing_api_key',
                ),
                401
            );
        }

        $stored_api_key = get_option( 'searchfit_webhook_api_key', '' );

        if ( empty( $stored_api_key ) ) {
            return new WP_REST_Response(
                array(
                    'success' => false,
                    'error'   => 'api_key_not_configured',
                ),
                500
            );
        }

        if ( ! hash_equals( $stored_api_key, $api_key ) ) {
            return new WP_REST_Response(
                array(
                    'success' => false,
                    'error'   => 'invalid_api_key',
                ),
                401
            );
        }

        return null;
    }

    /**
     * Handle article list request.
     *
     * @param WP_REST_Request $request The request object.
     * @return WP_REST_Response
     */
    public function handle_article_list( $request ) {
        $auth_error = $this->check_api_key( $request );
        if ( null !== $auth_error ) {
            return $auth_error;
        }

        // Enforced here because WordPress skips minimum/maximum on args that
        // define their own sanitize_callback.
        $per_page = min( 100, max( 1, (int) $request->get_param( 'per_page' ) ) );
        $page     = max( 1, (int) $request->get_param( 'page' ) );
        $status   = $request->get_param( 'status' );
        $author   = $request->get_param( 'author' );
        $search   = $request->get_param( 'search' );
        $orderby  = $request->get_param( 'orderby' );
        $order    = $request->get_param( 'order' );

        // Build query args.
        $args = array(
            'post_type'      => 'post',
            'posts_per_page' => $per_page,
            'paged'          => $page,
            'post_status'    => $status,
            'orderby'        => $orderby,
            'order'          => $order,
        );

        if ( ! empty( $author ) ) {
            $args['author'] = $author;
        }

        if ( ! empty( $search ) ) {
            $args['s'] = $search;
        }

        // Execute query.
        $query = new WP_Query( $args );

        // Format posts.
        $articles = array();
        foreach ( $query->posts as $post ) {
            $articles[] = $this->format_article_response( $post );
        }

        return new WP_REST_Response(
            array(
                'success'    => true,
                'articles'   => $articles,
                'pagination' => array(
                    'total'       => $query->found_posts,
                    'total_pages' => $query->max_num_pages,
                    'current'     => $page,
                    'per_page'    => $per_page,
                ),
            ),
            200
        );
    }

    /**
     * Handle get single article request.
     *
     * @param WP_REST_Request $request The request object.
     * @return WP_REST_Response|WP_Error
     */
    public function handle_article_get( $request ) {
        $auth_error = $this->check_api_key( $request );
        if ( null !== $auth_error ) {
            return $auth_error;
        }

        $post_id = $request->get_param( 'post_id' );

        // Check if post exists.
        $post = get_post( $post_id );
        if ( ! $post || 'post' !== $post->post_type ) {
            return new WP_Error(
                'post_not_found',
                __( 'Post not found.', 'searchfit' ),
                array( 'status' => 404 )
            );
        }

        return new WP_REST_Response(
            array(
                'success' => true,
                'article' => $this->format_article_response( $post ),
            ),
            200
        );
    }

    /**
     * Format article for API response.
     *
     * @param WP_Post $post The post object.
     * @return array
     */
    private function format_article_response( $post ) {
        // Get categories.
        $categories = get_the_category( $post->ID );
        $category_names = array();
        foreach ( $categories as $cat ) {
            $category_names[] = $cat->name;
        }

        // Get tags.
        $tags = get_the_tags( $post->ID );
        $tag_names = array();
        if ( $tags ) {
            foreach ( $tags as $tag ) {
                $tag_names[] = $tag->name;
            }
        }

        // Get featured image.
        $featured_image = null;
        if ( has_post_thumbnail( $post->ID ) ) {
            $attachment_id = get_post_thumbnail_id( $post->ID );
            $featured_image = array(
                'attachment_id' => $attachment_id,
                'url'           => wp_get_attachment_url( $attachment_id ),
                'alt'           => get_post_meta( $attachment_id, '_wp_attachment_image_alt', true ),
            );
        }

        // Get custom meta.
        $all_meta = get_post_meta( $post->ID );
        $custom_meta = array();
        foreach ( $all_meta as $key => $values ) {
            // Only include SearchFIT meta fields.
            if ( 0 === strpos( $key, 'searchfit_' ) || 0 === strpos( $key, '_searchfit_' ) ) {
                $clean_key = str_replace( array( 'searchfit_', '_searchfit_' ), '', $key );
                $custom_meta[ $clean_key ] = is_array( $values ) && count( $values ) === 1 ? $values[0] : $values;
            }
        }

        return array(
            'id'             => $post->ID,
            'title'          => $post->post_title,
            'content'        => apply_filters( 'searchfit_the_content', $post->post_content ),
            'excerpt'        => $post->post_excerpt,
            'status'         => $post->post_status,
            'author_id'      => $post->post_author,
            'author_name'    => get_the_author_meta( 'display_name', $post->post_author ),
            'categories'     => $category_names,
            'tags'           => $tag_names,
            'featured_image' => $featured_image,
            'url'            => get_permalink( $post->ID ),
            'edit_url'       => get_edit_post_link( $post->ID, 'raw' ),
            'created_at'     => $post->post_date,
            'updated_at'     => $post->post_modified,
            'meta'           => $custom_meta,
        );
    }

    /**
     * Handle article submission webhook.
     *
     * @param WP_REST_Request $request The request object.
     * @return WP_REST_Response|WP_Error
     */
    public function handle_article_submission( $request ) {
        $auth_error = $this->check_api_key( $request );
        if ( null !== $auth_error ) {
            return $auth_error;
        }

        $title            = $request->get_param( 'title' );
        $slug             = $request->get_param( 'slug' );
        $content          = $request->get_param( 'content' );
        $excerpt          = $request->get_param( 'excerpt' );
        $meta_description = $request->get_param( 'meta_description' );
        $keywords         = $request->get_param( 'keywords' );
        $language         = $request->get_param( 'language' );

        // Slug-based upsert: if a post with this slug already exists, update it.
        $existing_post_id = ! empty( $slug ) ? $this->find_post_id_by_slug( $slug ) : 0;
        $is_upsert        = ( $existing_post_id > 0 );

        // Status: explicit > (upsert: existing post status) > settings default > 'draft'.
        // Without this branch, an upsert with no explicit status would silently
        // demote a published post back to draft.
        $status = $request->get_param( 'status' );
        if ( empty( $status ) ) {
            if ( $is_upsert ) {
                $status = get_post_status( $existing_post_id );
            }
            if ( empty( $status ) ) {
                $status = get_option( 'searchfit_default_post_status', 'draft' );
            }
            if ( ! in_array( $status, array( 'draft', 'publish', 'pending', 'private', 'future' ), true ) ) {
                $status = 'draft';
            }
        }

        // Author: explicit > (upsert: existing post author) > settings default > first admin.
        $author_id = $request->get_param( 'author_id' );
        if ( empty( $author_id ) ) {
            if ( $is_upsert ) {
                $author_id = (int) get_post_field( 'post_author', $existing_post_id );
            }
            if ( empty( $author_id ) ) {
                $author_id = $this->get_default_author_id();
            }
        } else {
            $author = get_user_by( 'id', $author_id );
            if ( ! $author ) {
                return new WP_Error(
                    'invalid_author',
                    __( 'Invalid author ID specified.', 'searchfit' ),
                    array( 'status' => 400 )
                );
            }
        }

        // Pre-process content. Order matters:
        //   1. JSON-LD extraction runs on raw input — wp_kses_post would
        //      strip <script> tags before we'd had a chance to validate them.
        //      The extracted scripts are JSON-decoded, re-encoded via
        //      wp_json_encode, and stored as post meta for wp_head injection.
        //   2. KSES + iframe allowlist (sanitize_post_content) sanitizes
        //      everything else — runs ONCE here, deliberately replacing the
        //      sanitize_callback on the args definition.
        //   3. HTML normalization (balanceTags, fix <p><div>, drop stray </a>).
        //   4. Optional duplicate-hero stripping when a featured image is set.
        $content = is_string( $content ) ? $content : '';
        $jsonld_scripts = $this->extract_jsonld_scripts( $content );
        $content        = self::sanitize_post_content( $content );
        $content        = $this->normalize_html( $content );
        $content        = $this->maybe_strip_duplicate_hero( $content, $request );

        // Build post data. Insert/update with placeholders still in content;
        // we render the image HTML in a single pass below now that we have the
        // post_id (avoids the double-upload that the previous two-pass flow
        // performed).
        $post_data = array(
            'post_title'   => $title,
            'post_content' => $content,
            'post_status'  => $status,
            'post_type'    => 'post',
            'post_author'  => $author_id,
        );
        if ( ! empty( $excerpt ) ) {
            $post_data['post_excerpt'] = $excerpt;
        }
        if ( ! empty( $slug ) ) {
            $post_data['post_name'] = $slug;
        }

        if ( $is_upsert ) {
            $post_data['ID'] = $existing_post_id;
        }
        $post_id = self::save_post( $post_data );
        if ( is_wp_error( $post_id ) ) {
            return new WP_Error(
                $is_upsert ? 'post_update_failed' : 'post_creation_failed',
                $post_id->get_error_message(),
                array( 'status' => 500 )
            );
        }
        $post_id = (int) $post_id;

        // Single-pass image processing now that we have a post_id.
        $uploaded_images = array();
        $images          = $request->get_param( 'images' );
        if ( ! empty( $images ) && is_array( $images ) ) {
            $rendered = $this->process_content_images( $content, $images, $post_id, $uploaded_images );
            self::save_post(
                array(
                    'ID'           => $post_id,
                    'post_content' => $rendered,
                )
            );
        }

        // Categories: explicit > settings default (only on create).
        $categories = $request->get_param( 'categories' );
        if ( ! empty( $categories ) && is_array( $categories ) ) {
            $category_ids = $this->process_categories( $categories );
            if ( ! empty( $category_ids ) ) {
                wp_set_post_categories( $post_id, $category_ids );
            }
        } elseif ( ! $is_upsert ) {
            $default_category = (int) get_option( 'searchfit_default_category', 0 );
            if ( $default_category > 0 && term_exists( $default_category, 'category' ) ) {
                wp_set_post_categories( $post_id, array( $default_category ) );
            }
        }

        // Tags: explicit > settings default (only on create).
        $tags = $request->get_param( 'tags' );
        if ( ! empty( $tags ) && is_array( $tags ) ) {
            wp_set_post_tags( $post_id, $tags );
        } elseif ( ! $is_upsert ) {
            $default_tags = get_option( 'searchfit_default_tags', array() );
            if ( ! empty( $default_tags ) && is_array( $default_tags ) ) {
                $valid = array();
                foreach ( $default_tags as $tag_id ) {
                    $tag_id = (int) $tag_id;
                    if ( $tag_id > 0 && term_exists( $tag_id, 'post_tag' ) ) {
                        $valid[] = $tag_id;
                    }
                }
                if ( ! empty( $valid ) ) {
                    wp_set_post_tags( $post_id, $valid );
                }
            }
        }

        // Featured image.
        $featured_image_result = $this->handle_featured_image( $post_id, $request );

        // Custom meta with denylist.
        $meta = $request->get_param( 'meta' );
        if ( ! empty( $meta ) && is_array( $meta ) ) {
            $this->apply_custom_meta( $post_id, $meta );
        }

        // SEO meta sync (Yoast / Rank Math / SEOPress / AIOSEO).
        if ( ! empty( $title ) || ! empty( $meta_description ) || ! empty( $keywords ) ) {
            $this->update_seo_meta( $post_id, $title, $meta_description, $keywords );
        }

        // Multilingual language assignment via official APIs.
        if ( ! empty( $language ) ) {
            $this->set_post_language( $post_id, $language );
        }

        // Persist validated JSON-LD for wp_head injection.
        $this->store_jsonld_for_post( $post_id, $jsonld_scripts );

        // Provenance markers.
        if ( ! $is_upsert ) {
            update_post_meta( $post_id, '_searchfit_webhook_created', true );
            update_post_meta( $post_id, '_searchfit_webhook_created_at', current_time( 'mysql' ) );
        } else {
            update_post_meta( $post_id, '_searchfit_webhook_updated_at', current_time( 'mysql' ) );
            update_post_meta(
                $post_id,
                '_searchfit_webhook_update_count',
                (int) get_post_meta( $post_id, '_searchfit_webhook_update_count', true ) + 1
            );
        }

        $total_images = count( $uploaded_images ) + ( $featured_image_result ? 1 : 0 );
        update_post_meta( $post_id, '_searchfit_images_count', $total_images );

        $this->log_webhook_activity(
            $is_upsert ? 'article_upserted' : 'article_created',
            array(
                'post_id'      => $post_id,
                'title'        => $title,
                'slug'         => $slug,
                'status'       => $status,
                'author_id'    => $author_id,
                'images_count' => $total_images,
            )
        );

        $post = get_post( $post_id );

        return new WP_REST_Response(
            array(
                'success'    => true,
                'message'    => $is_upsert
                    ? __( 'Article updated successfully (matched by slug).', 'searchfit' )
                    : __( 'Article created successfully.', 'searchfit' ),
                'post_id'    => $post_id,
                'upserted'   => $is_upsert,
                'post_url'   => get_permalink( $post_id ),
                'edit_url'   => get_edit_post_link( $post_id, 'raw' ),
                'status'     => $post->post_status,
                'author_id'  => (int) $post->post_author,
                'created_at' => $post->post_date,
                'images'     => array(
                    'featured'       => $featured_image_result,
                    'content_images' => $uploaded_images,
                    'total_count'    => $total_images,
                ),
            ),
            $is_upsert ? 200 : 201
        );
    }

    /**
     * Handle article update webhook.
     *
     * @param WP_REST_Request $request The request object.
     * @return WP_REST_Response|WP_Error
     */
    public function handle_article_update( $request ) {
        $auth_error = $this->check_api_key( $request );
        if ( null !== $auth_error ) {
            return $auth_error;
        }

        $post_id = (int) $request->get_param( 'post_id' );

        // Check if post exists.
        $existing_post = get_post( $post_id );
        if ( ! $existing_post || 'post' !== $existing_post->post_type ) {
            return new WP_Error(
                'post_not_found',
                __( 'Post not found.', 'searchfit' ),
                array( 'status' => 404 )
            );
        }

        $changes         = array();
        $post_data       = array( 'ID' => $post_id );
        $uploaded_images = array();
        $jsonld_scripts  = null; // null = content not updated, so don't touch existing JSON-LD.

        // Title.
        $title = $request->get_param( 'title' );
        if ( ! empty( $title ) ) {
            $post_data['post_title'] = $title;
            $changes[]               = 'title';
        }

        // Slug.
        $slug = $request->get_param( 'slug' );
        if ( ! empty( $slug ) ) {
            $post_data['post_name'] = $slug;
            $changes[]              = 'slug';
        }

        // Content (raw → JSON-LD extract → KSES sanitize → normalize → hero dedup → image rendering).
        // See handle_article_submission() for the rationale on processing order.
        $content = $request->get_param( 'content' );
        if ( ! empty( $content ) ) {
            $content        = is_string( $content ) ? $content : '';
            $jsonld_scripts = $this->extract_jsonld_scripts( $content );
            $content        = self::sanitize_post_content( $content );
            $content        = $this->normalize_html( $content );
            $content        = $this->maybe_strip_duplicate_hero( $content, $request );

            $images = $request->get_param( 'images' );
            if ( ! empty( $images ) && is_array( $images ) ) {
                $content = $this->process_content_images( $content, $images, $post_id, $uploaded_images );
            }

            $post_data['post_content'] = $content;
            $changes[]                 = 'content';
        }

        // Status.
        $status = $request->get_param( 'status' );
        if ( ! empty( $status ) ) {
            $post_data['post_status'] = $status;
            $changes[]                = 'status';
        }

        // Excerpt.
        $excerpt = $request->get_param( 'excerpt' );
        if ( ! empty( $excerpt ) ) {
            $post_data['post_excerpt'] = $excerpt;
            $changes[]                 = 'excerpt';
        }

        // Author.
        $author_id = $request->get_param( 'author_id' );
        if ( ! empty( $author_id ) ) {
            $author = get_user_by( 'id', $author_id );
            if ( ! $author ) {
                return new WP_Error(
                    'invalid_author',
                    __( 'Invalid author ID specified.', 'searchfit' ),
                    array( 'status' => 400 )
                );
            }
            $post_data['post_author'] = $author_id;
            $changes[]                = 'author';
        }

        $result = self::save_post( $post_data );
        if ( is_wp_error( $result ) ) {
            return new WP_Error(
                'post_update_failed',
                $result->get_error_message(),
                array( 'status' => 500 )
            );
        }

        // Categories.
        $categories = $request->get_param( 'categories' );
        if ( ! empty( $categories ) && is_array( $categories ) ) {
            $category_ids = $this->process_categories( $categories );
            if ( ! empty( $category_ids ) ) {
                wp_set_post_categories( $post_id, $category_ids );
                $changes[] = 'categories';
            }
        }

        // Tags.
        $tags = $request->get_param( 'tags' );
        if ( ! empty( $tags ) && is_array( $tags ) ) {
            wp_set_post_tags( $post_id, $tags );
            $changes[] = 'tags';
        }

        // Featured image.
        $featured_image_result = null;
        if ( $request->get_param( 'featured_image_url' ) || $request->get_param( 'featured_image' ) ) {
            $featured_image_result = $this->handle_featured_image( $post_id, $request );
            if ( $featured_image_result ) {
                $changes[] = 'featured_image';
            }
        }

        // Custom meta with denylist.
        $meta = $request->get_param( 'meta' );
        if ( ! empty( $meta ) && is_array( $meta ) ) {
            $applied = $this->apply_custom_meta( $post_id, $meta );
            if ( ! empty( $applied ) ) {
                $changes[] = 'meta';
            }
        }

        // SEO meta sync — only if relevant fields are present.
        $meta_description = $request->get_param( 'meta_description' );
        $keywords         = $request->get_param( 'keywords' );
        if ( ! empty( $title ) || ! empty( $meta_description ) || ! empty( $keywords ) ) {
            // For SEO sync, prefer the new title; fall back to the existing one
            // so updating only the description still produces a coherent SEO record.
            $seo_title = ! empty( $title ) ? $title : get_the_title( $post_id );
            $this->update_seo_meta( $post_id, $seo_title, $meta_description, $keywords );
            $changes[] = 'seo_meta';
        }

        // Multilingual language assignment.
        $language = $request->get_param( 'language' );
        if ( ! empty( $language ) ) {
            $this->set_post_language( $post_id, $language );
            $changes[] = 'language';
        }

        // Update stored JSON-LD only if content was supplied (otherwise leave alone).
        if ( null !== $jsonld_scripts ) {
            $this->store_jsonld_for_post( $post_id, $jsonld_scripts );
        }

        // Provenance markers.
        update_post_meta( $post_id, '_searchfit_webhook_updated_at', current_time( 'mysql' ) );
        update_post_meta(
            $post_id,
            '_searchfit_webhook_update_count',
            (int) get_post_meta( $post_id, '_searchfit_webhook_update_count', true ) + 1
        );

        $this->log_webhook_activity(
            'article_updated',
            array(
                'post_id' => $post_id,
                'changes' => $changes,
                'status'  => get_post_status( $post_id ),
            )
        );

        $post = get_post( $post_id );

        return new WP_REST_Response(
            array(
                'success'    => true,
                'message'    => __( 'Article updated successfully.', 'searchfit' ),
                'post_id'    => $post_id,
                'post_url'   => get_permalink( $post_id ),
                'edit_url'   => get_edit_post_link( $post_id, 'raw' ),
                'status'     => $post->post_status,
                'author_id'  => (int) $post->post_author,
                'updated_at' => $post->post_modified,
                'changes'    => $changes,
                'images'     => array(
                    'featured'       => $featured_image_result,
                    'content_images' => $uploaded_images,
                ),
            ),
            200
        );
    }

    /**
     * Handle media upload webhook.
     *
     * @param WP_REST_Request $request The request object.
     * @return WP_REST_Response|WP_Error
     */
    public function handle_media_upload( $request ) {
        $auth_error = $this->check_api_key( $request );
        if ( null !== $auth_error ) {
            return $auth_error;
        }

        require_once ABSPATH . 'wp-admin/includes/media.php';
        require_once ABSPATH . 'wp-admin/includes/file.php';
        require_once ABSPATH . 'wp-admin/includes/image.php';

        $file_url = $request->get_param( 'file_url' );
        $title    = $request->get_param( 'title' );
        $alt      = $request->get_param( 'alt' );
        $caption  = $request->get_param( 'caption' );
        $desc     = $request->get_param( 'description' );

        // Get author ID.
        $author_id = $request->get_param( 'author_id' );
        if ( empty( $author_id ) ) {
            $author_id = $this->get_default_author_id();
        } else {
            // Validate the author exists.
            $author = get_user_by( 'id', $author_id );
            if ( ! $author ) {
                return new WP_Error(
                    'invalid_author',
                    __( 'Invalid author ID specified.', 'searchfit' ),
                    array( 'status' => 400 )
                );
            }
        }

        // SSRF guard — refuse private/loopback/link-local hosts before any
        // outbound HTTP. Without this, a leaked API key could be used to
        // probe internal services or read cloud metadata endpoints.
        if ( ! $this->is_safe_remote_url( $file_url ) ) {
            return new WP_Error(
                'unsafe_url',
                __( 'Refusing to fetch URL: host is not publicly resolvable.', 'searchfit' ),
                array( 'status' => 400 )
            );
        }

        // Download the file.
        $tmp = $this->download_remote_file( $file_url );

        if ( is_wp_error( $tmp ) ) {
            return new WP_Error(
                'download_failed',
                sprintf(
                    // translators: %s: error message.
                    __( 'Failed to download file: %s', 'searchfit' ),
                    $tmp->get_error_message()
                ),
                array( 'status' => 400 )
            );
        }

        // Get file info.
        $filename = basename( wp_parse_url( $file_url, PHP_URL_PATH ) );

        // If no extension, try to detect from file.
        if ( ! pathinfo( $filename, PATHINFO_EXTENSION ) ) {
            $filetype = wp_check_filetype( $tmp );
            if ( $filetype['ext'] ) {
                $filename .= '.' . $filetype['ext'];
            } else {
                $filename .= '.jpg';
            }
        }

        $file_array = array(
            'name'     => $filename,
            'tmp_name' => $tmp,
        );

        // Prepare attachment data.
        $attachment_data = array(
            'post_author' => $author_id,
        );

        if ( ! empty( $title ) ) {
            $attachment_data['post_title'] = sanitize_text_field( $title );
        }

        if ( ! empty( $caption ) ) {
            $attachment_data['post_excerpt'] = sanitize_textarea_field( $caption );
        }

        if ( ! empty( $desc ) ) {
            $attachment_data['post_content'] = sanitize_textarea_field( $desc );
        }

        // Upload the file.
        $attachment_id = media_handle_sideload( $file_array, 0, null, $attachment_data );

        // Clean up temp file.
        if ( file_exists( $tmp ) ) {
            wp_delete_file( $tmp );
        }

        if ( is_wp_error( $attachment_id ) ) {
            return new WP_Error(
                'upload_failed',
                sprintf(
                    // translators: %s: error message.
                    __( 'Failed to upload file: %s', 'searchfit' ),
                    $attachment_id->get_error_message()
                ),
                array( 'status' => 500 )
            );
        }

        // Set alt text if provided.
        if ( ! empty( $alt ) ) {
            update_post_meta( $attachment_id, '_wp_attachment_image_alt', sanitize_text_field( $alt ) );
        }

        // Mark as uploaded via SearchFIT.
        update_post_meta( $attachment_id, '_searchfit_webhook_uploaded', true );
        update_post_meta( $attachment_id, '_searchfit_webhook_uploaded_at', current_time( 'mysql' ) );

        // Get attachment info.
        $attachment = get_post( $attachment_id );
        $metadata   = wp_get_attachment_metadata( $attachment_id );

        // Log the upload.
        $this->log_webhook_activity(
            'media_uploaded',
            array(
                'attachment_id' => $attachment_id,
                'file_url'      => $file_url,
                'author_id'     => $author_id,
                'mime_type'     => $attachment->post_mime_type,
            )
        );

        return new WP_REST_Response(
            array(
                'success'       => true,
                'message'       => __( 'Media uploaded successfully.', 'searchfit' ),
                'attachment_id' => $attachment_id,
                'url'           => wp_get_attachment_url( $attachment_id ),
                'file_path'     => get_attached_file( $attachment_id ),
                'mime_type'     => $attachment->post_mime_type,
                'title'         => $attachment->post_title,
                'alt'           => get_post_meta( $attachment_id, '_wp_attachment_image_alt', true ),
                'caption'       => $attachment->post_excerpt,
                'description'   => $attachment->post_content,
                'author_id'     => $author_id,
                'uploaded_at'   => $attachment->post_date,
                'metadata'      => $metadata,
            ),
            201
        );
    }

    /**
     * Handle featured image upload.
     *
     * @param int             $post_id The post ID.
     * @param WP_REST_Request $request The request object.
     * @return array|false
     */
    private function handle_featured_image( $post_id, $request ) {
        $featured_image     = $request->get_param( 'featured_image' );
        $featured_image_url = $request->get_param( 'featured_image_url' );

        // Handle featured_image object with attachment_id.
        if ( ! empty( $featured_image ) && is_array( $featured_image ) ) {
            if ( ! empty( $featured_image['attachment_id'] ) ) {
                // Use existing attachment ID.
                $attachment_id = absint( $featured_image['attachment_id'] );
                if ( wp_attachment_is_image( $attachment_id ) ) {
                    set_post_thumbnail( $post_id, $attachment_id );
                    return array(
                        'attachment_id' => $attachment_id,
                        'url'           => wp_get_attachment_url( $attachment_id ),
                    );
                }
            } elseif ( ! empty( $featured_image['url'] ) ) {
                // Download and upload image from URL.
                return $this->upload_image_with_metadata( $post_id, $featured_image, true );
            }
        } elseif ( ! empty( $featured_image_url ) ) {
            // Handle simple URL string.
            return $this->upload_image_with_metadata( $post_id, array( 'url' => $featured_image_url ), true );
        }

        return false;
    }

    /**
     * Upload an image with metadata.
     *
     * @param int   $post_id      The post ID to attach to.
     * @param array $image_data   Image data with url, alt, caption, title, description.
     * @param bool  $set_featured Whether to set as featured image.
     * @return array|false Array with attachment info on success, false on failure.
     */
    private function upload_image_with_metadata( $post_id, $image_data, $set_featured = false ) {
        require_once ABSPATH . 'wp-admin/includes/media.php';
        require_once ABSPATH . 'wp-admin/includes/file.php';
        require_once ABSPATH . 'wp-admin/includes/image.php';

        $url = isset( $image_data['url'] ) ? $image_data['url'] : '';

        if ( empty( $url ) ) {
            return false;
        }

        // SSRF guard — refuse private/loopback/link-local hosts.
        if ( ! $this->is_safe_remote_url( $url ) ) {
            return false;
        }

        // Download the image.
        $tmp = $this->download_remote_file( $url );

        if ( is_wp_error( $tmp ) ) {
            return false;
        }

        // Get file info.
        $filename = basename( wp_parse_url( $url, PHP_URL_PATH ) );

        // If no extension, default to jpg.
        if ( ! pathinfo( $filename, PATHINFO_EXTENSION ) ) {
            $filename .= '.jpg';
        }

        $file_array = array(
            'name'     => $filename,
            'tmp_name' => $tmp,
        );

        // Prepare attachment data.
        $attachment_data = array();

        if ( ! empty( $image_data['title'] ) ) {
            $attachment_data['post_title'] = sanitize_text_field( $image_data['title'] );
        }

        if ( ! empty( $image_data['caption'] ) ) {
            $attachment_data['post_excerpt'] = sanitize_textarea_field( $image_data['caption'] );
        }

        if ( ! empty( $image_data['description'] ) ) {
            $attachment_data['post_content'] = sanitize_textarea_field( $image_data['description'] );
        }

        // Upload the image.
        $attachment_id = media_handle_sideload( $file_array, $post_id, null, $attachment_data );

        // Clean up temp file.
        if ( file_exists( $tmp ) ) {
            wp_delete_file( $tmp );
        }

        if ( is_wp_error( $attachment_id ) ) {
            return false;
        }

        // Set alt text.
        if ( ! empty( $image_data['alt'] ) ) {
            update_post_meta( $attachment_id, '_wp_attachment_image_alt', sanitize_text_field( $image_data['alt'] ) );
        }

        // Set as featured image if requested.
        if ( $set_featured ) {
            set_post_thumbnail( $post_id, $attachment_id );
        }

        return array(
            'attachment_id' => $attachment_id,
            'url'           => wp_get_attachment_url( $attachment_id ),
            'alt'           => isset( $image_data['alt'] ) ? $image_data['alt'] : '',
            'caption'       => isset( $image_data['caption'] ) ? $image_data['caption'] : '',
            'title'         => isset( $image_data['title'] ) ? $image_data['title'] : '',
        );
    }

    /**
     * Process content images and replace placeholders.
     *
     * @param string $content         The post content.
     * @param array  $images          Array of image data.
     * @param int    $post_id         The post ID (0 if not yet created).
     * @param array  $uploaded_images Reference to track uploaded images.
     * @return string Modified content with image HTML.
     */
    private function process_content_images( $content, $images, $post_id, &$uploaded_images ) {
        foreach ( $images as $image ) {
            if ( empty( $image['placeholder'] ) || empty( $image['url'] ) ) {
                continue;
            }

            $placeholder = $image['placeholder'];

            // Upload the image.
            $result = $this->upload_image_with_metadata( $post_id, $image, false );

            if ( ! $result ) {
                // If upload failed, remove placeholder.
                $content = str_replace( $placeholder, '', $content );
                continue;
            }

            $uploaded_images[] = $result;

            // Build image HTML.
            $img_html = $this->build_image_html( $result, $image );

            // Replace placeholder with image HTML.
            $content = str_replace( $placeholder, $img_html, $content );
        }

        return $content;
    }

    /**
     * Build image HTML with optional figure/figcaption.
     *
     * @param array $result     Upload result with attachment info.
     * @param array $image_data Original image data.
     * @return string Image HTML.
     */
    private function build_image_html( $result, $image_data ) {
        $attachment_id = $result['attachment_id'];
        $alt           = esc_attr( $result['alt'] );
        $caption       = isset( $image_data['caption'] ) ? $image_data['caption'] : '';
        $link          = isset( $image_data['link'] ) ? esc_url( $image_data['link'] ) : '';
        $align         = isset( $image_data['align'] ) ? $image_data['align'] : 'none';
        $size          = isset( $image_data['size'] ) && is_string( $image_data['size'] ) ? sanitize_html_class( $image_data['size'], 'large' ) : 'large';

        // Only real WordPress alignments may reach the class attribute.
        if ( ! in_array( $align, array( 'left', 'center', 'right', 'wide', 'full' ), true ) ) {
            $align = 'none';
        }

        // Get image at specified size.
        $img_src    = wp_get_attachment_image_src( $attachment_id, $size );
        $img_url    = $img_src ? $img_src[0] : $result['url'];
        $img_width  = $img_src ? $img_src[1] : '';
        $img_height = $img_src ? $img_src[2] : '';

        // Build img tag.
        $img_attrs = array(
            'src'   => esc_url( $img_url ),
            'alt'   => $alt,
            'class' => 'wp-image-' . $attachment_id,
        );

        if ( $img_width ) {
            $img_attrs['width'] = $img_width;
        }
        if ( $img_height ) {
            $img_attrs['height'] = $img_height;
        }

        $img_tag = '<img';
        foreach ( $img_attrs as $attr => $value ) {
            $img_tag .= ' ' . $attr . '="' . esc_attr( $value ) . '"';
        }
        $img_tag .= ' />';

        // Wrap in link if provided.
        if ( $link ) {
            $img_tag = '<a href="' . $link . '">' . $img_tag . '</a>';
        }

        // Build block HTML.
        $align_class = 'none' !== $align ? ' align' . $align : '';

        $html  = '<!-- wp:image {"id":' . $attachment_id . ',"sizeSlug":"' . esc_attr( $size ) . '"} -->';
        $html .= '<figure class="wp-block-image size-' . esc_attr( $size ) . $align_class . '">';
        $html .= $img_tag;

        if ( ! empty( $caption ) ) {
            $html .= '<figcaption class="wp-element-caption">' . wp_kses_post( $caption ) . '</figcaption>';
        }

        $html .= '</figure>';
        $html .= '<!-- /wp:image -->';

        return $html;
    }

    /**
     * Health check endpoint.
     *
     * @param WP_REST_Request $request The request object.
     * @return WP_REST_Response
     */
    public function health_check( $request ) {
        return new WP_REST_Response(
            array(
                'success' => true,
                'message' => __( 'SearchFIT webhook is operational.', 'searchfit' ),
                'version' => SEARCHFIT_VERSION,
                'site'    => get_bloginfo( 'name' ),
                'time'    => current_time( 'c' ),
            ),
            200
        );
    }

    /**
     * Get default author ID for webhook-created posts.
     *
     * @return int
     */
    private function get_default_author_id() {
        // Check if a default author is set in options.
        $default_author = get_option( 'searchfit_default_author', 0 );
        
        if ( ! empty( $default_author ) ) {
            $user = get_user_by( 'id', $default_author );
            if ( $user ) {
                return $default_author;
            }
        }

        // Fall back to first administrator.
        $admins = get_users(
            array(
                'role'    => 'administrator',
                'number'  => 1,
                'orderby' => 'ID',
                'order'   => 'ASC',
            )
        );

        if ( ! empty( $admins ) ) {
            return $admins[0]->ID;
        }

        return 1;
    }

    /**
     * Process category names/IDs and return category IDs.
     *
     * @param array $categories Array of category names or IDs.
     * @return array Category IDs.
     */
    private function process_categories( $categories ) {
        $category_ids = array();

        foreach ( $categories as $category ) {
            if ( is_numeric( $category ) ) {
                $term = get_term( (int) $category, 'category' );
                if ( $term && ! is_wp_error( $term ) ) {
                    $category_ids[] = (int) $category;
                }
            } else {
                $term = get_term_by( 'name', $category, 'category' );
                if ( $term ) {
                    $category_ids[] = $term->term_id;
                } else {
                    $new_term = wp_insert_term( $category, 'category' );
                    if ( ! is_wp_error( $new_term ) ) {
                        $category_ids[] = $new_term['term_id'];
                    }
                }
            }
        }

        return $category_ids;
    }

    /**
     * Log webhook activity.
     *
     * @param string $action The action being logged.
     * @param array  $data   Additional data to log.
     */
    private function log_webhook_activity( $action, $data = array() ) {
        $log = get_option( 'searchfit_webhook_log', array() );

        // Keep only the last 100 entries.
        if ( count( $log ) >= 100 ) {
            $log = array_slice( $log, -99 );
        }

        $log[] = array(
            'action'    => $action,
            'data'      => $data,
            'timestamp' => current_time( 'mysql' ),
            'ip'        => $this->get_client_ip(),
        );

        update_option( 'searchfit_webhook_log', $log, false );
    }

    /**
     * Get client IP address.
     *
     * @return string
     */
    private function get_client_ip() {
        $ip = '';

        // phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotValidated
        if ( ! empty( $_SERVER['HTTP_CLIENT_IP'] ) ) {
            $ip = sanitize_text_field( wp_unslash( $_SERVER['HTTP_CLIENT_IP'] ) );
        } elseif ( ! empty( $_SERVER['HTTP_X_FORWARDED_FOR'] ) ) {
            $ip = sanitize_text_field( wp_unslash( $_SERVER['HTTP_X_FORWARDED_FOR'] ) );
        } elseif ( ! empty( $_SERVER['REMOTE_ADDR'] ) ) {
            $ip = sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) );
        }
        // phpcs:enable

        return $ip;
    }

    /**
     * Generate a secure API key.
     *
     * @return string
     */
    public static function generate_api_key() {
        $bytes = random_bytes( 32 );
        return 'sf_' . bin2hex( $bytes );
    }

    /**
     * Get the webhook URL.
     *
     * @return string
     */
    public static function get_webhook_url() {
        return rest_url( self::API_NAMESPACE . '/articles' );
    }

    /**
     * Get the media upload URL.
     *
     * @return string
     */
    public static function get_media_url() {
        return rest_url( self::API_NAMESPACE . '/media' );
    }

    /**
     * Get the health check URL.
     *
     * @return string
     */
    public static function get_health_url() {
        return rest_url( self::API_NAMESPACE . '/health' );
    }

    // -----------------------------------------------------------------------
    // Helpers added in 1.3.0 — content processing, integrations, hardening.
    // -----------------------------------------------------------------------

    /**
     * Find an existing post ID by slug.
     *
     * Public so the CSV importer (SearchFIT_Importer) can share the same
     * slug-upsert lookup used by the webhook.
     *
     * @param string $slug
     * @return int 0 if no post matches.
     */
    public function find_post_id_by_slug( $slug ) {
        $slug = sanitize_title( $slug );
        if ( '' === $slug ) {
            return 0;
        }
        $post = get_page_by_path( $slug, OBJECT, 'post' );
        // get_page_by_path() also returns attachments. Treating one as a match
        // would turn the media item into a post.
        return ( $post && 'post' === $post->post_type ) ? (int) $post->ID : 0;
    }

    /**
     * Insert or update a post from unslashed data.
     *
     * wp_insert_post() / wp_update_post() expect slashed input and strip one
     * level of backslashes, so unslashed content lost every "\" (code samples,
     * regexes, Windows paths). Also keeps the scoped iframe rule active during
     * the save: API requests have no logged-in user, so WordPress runs its own
     * KSES pass here, which would remove the embeds we just allowlisted.
     *
     * Content must already have been through sanitize_post_content().
     *
     * @param array $post_data Unslashed post fields. Updates when ID is set.
     * @return int|WP_Error
     */
    public static function save_post( array $post_data ) {
        $allow_embeds = (bool) get_option( 'searchfit_allow_embeds', false );
        $post_data    = wp_slash( $post_data );

        if ( $allow_embeds ) {
            add_filter( 'wp_kses_allowed_html', array( __CLASS__, 'allow_iframe_in_post_kses' ), 10, 2 );
        }
        $result = empty( $post_data['ID'] )
            ? wp_insert_post( $post_data, true )
            : wp_update_post( $post_data, true );
        if ( $allow_embeds ) {
            remove_filter( 'wp_kses_allowed_html', array( __CLASS__, 'allow_iframe_in_post_kses' ), 10 );
        }

        return $result;
    }

    /**
     * Light HTML normalization for content received via webhook.
     * Fixes common upstream malformations without weakening KSES.
     *
     * Public so the CSV importer can reuse the same normalization.
     *
     * @param string $html
     * @return string
     */
    public function normalize_html( $html ) {
        if ( ! is_string( $html ) || '' === $html ) {
            return $html;
        }
        // Unwrap a block-level <div> mistakenly nested inside <p>.
        $html = preg_replace( '/<p>\s*(<div[^>]*>.*?<\/div>)\s*<\/p>/is', '$1', $html );
        // Drop a stray closing </a> immediately before a wrapper close.
        $html = preg_replace( '/<\/a>(\s*<\/(p|div)>)/i', '$1', $html );
        // Balance any remaining unclosed/mismatched tags.
        if ( function_exists( 'balanceTags' ) ) {
            $html = balanceTags( $html, true );
        }
        return $html;
    }

    /**
     * Extract JSON-LD <script> blocks from content.
     *
     * Each script's payload is parsed as JSON; invalid JSON is dropped (not
     * stored, not re-emitted). Valid payloads are re-encoded via wp_json_encode
     * so the stored form can never contain raw HTML — the only thing put back
     * into the page later is `wp_json_encode($decoded)`. This eliminates the
     * stored-XSS surface that exists if you re-emit raw <script> bodies.
     *
     * @param string $content Mutated: matched <script> blocks are removed.
     * @return array<int,string> Validated, re-encoded JSON strings.
     */
    private function extract_jsonld_scripts( &$content ) {
        $valid = array();
        if ( ! is_string( $content ) || '' === $content ) {
            return $valid;
        }
        $pattern = '/<script[^>]*type=["\']application\/ld\+json["\'][^>]*>(.*?)<\/script>/is';
        if ( ! preg_match_all( $pattern, $content, $matches ) ) {
            return $valid;
        }
        // Aggressive re-encoding flags. PHP's default already escapes "/"
        // (so `</script>` becomes `<\/script>`), but adding HEX_TAG / HEX_AMP /
        // HEX_APOS / HEX_QUOT belts-and-braces against any conceivable HTML
        // context breakout — `<`, `>`, `&`, `'`, `"` all become `\uXXXX`.
        $encode_flags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT;
        foreach ( $matches[1] as $json_text ) {
            $decoded = json_decode( trim( $json_text ), true );
            if ( null === $decoded && JSON_ERROR_NONE !== json_last_error() ) {
                continue;
            }
            $reencoded = wp_json_encode( $decoded, $encode_flags );
            if ( false !== $reencoded ) {
                $valid[] = $reencoded;
            }
        }
        $content = preg_replace( $pattern, '', $content );
        return $valid;
    }

    /**
     * Remove the first <h1> from content (used to avoid duplicate display
     * when the title is also rendered separately).
     */
    private function remove_first_h1( $content ) {
        return preg_replace( '/<h1[^>]*>.*?<\/h1>/is', '', $content, 1 );
    }

    /**
     * Remove the first <img> from content (used when a featured image is set).
     */
    private function remove_first_image( $content ) {
        return preg_replace( '/<img[^>]*>/i', '', $content, 1 );
    }

    /**
     * Assign a post to a language using the multilingual plugin's official API.
     *
     * Polylang: pll_set_post_language(). WPML: the documented action
     * `wpml_set_element_language_details`. We never write directly to WPML's
     * icl_translations table — that's a private schema.
     *
     * Public so the CSV importer can assign a language from the Locale column.
     *
     * @return bool
     */
    public function set_post_language( $post_id, $lang ) {
        if ( ! $post_id || ! is_string( $lang ) || '' === $lang ) {
            return false;
        }
        $lang = sanitize_text_field( $lang );

        if ( function_exists( 'pll_set_post_language' ) ) {
            pll_set_post_language( $post_id, $lang );
            return true;
        }

        if ( defined( 'ICL_SITEPRESS_VERSION' ) ) {
            $post_type = get_post_type( $post_id );
            if ( ! $post_type ) {
                return false;
            }
            do_action(
                'wpml_set_element_language_details',
                array(
                    'element_id'           => (int) $post_id,
                    'element_type'         => 'post_' . $post_type,
                    'trid'                 => false,
                    'language_code'        => $lang,
                    'source_language_code' => null,
                )
            );
            return true;
        }

        return false;
    }

    /**
     * Sync SEO meta to whichever SEO plugin is installed
     * (Yoast, Rank Math, SEOPress, AIOSEO).
     *
     * Public so the CSV importer can sync the Meta Description / Target Keyword
     * columns through the same code path as the webhook.
     */
    public function update_seo_meta( $post_id, $title, $description, $keywords ) {
        if ( ! $post_id ) {
            return;
        }
        $title       = is_string( $title ) ? sanitize_text_field( $title ) : '';
        $description = is_string( $description ) ? sanitize_textarea_field( $description ) : '';
        $keywords    = is_string( $keywords ) ? sanitize_text_field( $keywords ) : '';

        if ( '' !== $title ) {
            update_post_meta( $post_id, '_yoast_wpseo_title', wp_slash( $title ) );
            update_post_meta( $post_id, 'rank_math_title', wp_slash( $title ) );
            update_post_meta( $post_id, '_seopress_titles_title', wp_slash( $title ) );
            update_post_meta( $post_id, '_aioseop_title', wp_slash( $title ) );
        }
        if ( '' !== $description ) {
            update_post_meta( $post_id, '_yoast_wpseo_metadesc', wp_slash( $description ) );
            update_post_meta( $post_id, 'rank_math_description', wp_slash( $description ) );
            update_post_meta( $post_id, '_seopress_titles_desc', wp_slash( $description ) );
            update_post_meta( $post_id, '_aioseop_description', wp_slash( $description ) );
        }
        if ( '' !== $keywords ) {
            update_post_meta( $post_id, '_yoast_wpseo_focuskw', wp_slash( $keywords ) );
            update_post_meta( $post_id, 'rank_math_focus_keyword', wp_slash( $keywords ) );
            update_post_meta( $post_id, '_seopress_analysis_target_kw', wp_slash( $keywords ) );
            update_post_meta( $post_id, '_aioseop_keywords', wp_slash( $keywords ) );
        }

        $this->sync_aioseo( $post_id, $description, $keywords );
    }

    /**
     * Sync to current All in One SEO, which keeps its data in its own table and
     * ignores the legacy _aioseop_* post meta.
     *
     * Limited to 4.9.9+, where Post::savePost() changes only the fields passed
     * in; earlier releases could reset the post's other SEO settings. The title
     * is left alone so the site's own title format keeps applying.
     *
     * @param int    $post_id
     * @param string $description Sanitized description, or ''.
     * @param string $keywords    Sanitized focus keyword, or ''.
     */
    private function sync_aioseo( $post_id, $description, $keywords ) {
        $model = '\\AIOSEO\\Plugin\\Common\\Models\\Post';
        if (
            ! defined( 'AIOSEO_VERSION' )
            || version_compare( AIOSEO_VERSION, '4.9.9', '<' )
            || ! is_callable( array( $model, 'savePost' ) )
            || ! is_callable( array( $model, 'getPost' ) )
        ) {
            return;
        }

        // Another plugin's internals must never break publishing.
        try {
            $data = array();
            if ( '' !== $description ) {
                $data['description'] = $description;
            }
            if ( '' !== $keywords ) {
                if ( version_compare( AIOSEO_VERSION, '5.0', '>=' ) ) {
                    $data['focus_keyword'] = $keywords;
                } else {
                    // 4.x stores focus and additional keyphrases together, so
                    // start from the saved value to keep the additional ones.
                    $saved      = call_user_func( array( $model, 'getPost' ), $post_id );
                    $keyphrases = isset( $saved->keyphrases ) ? $saved->keyphrases : array();
                    $keyphrases = is_string( $keyphrases ) ? json_decode( $keyphrases, true ) : json_decode( wp_json_encode( $keyphrases ), true );
                    $keyphrases = is_array( $keyphrases ) ? $keyphrases : array();
                    if ( ! isset( $keyphrases['focus'] ) || ! is_array( $keyphrases['focus'] ) ) {
                        $keyphrases['focus'] = array(
                            'score'    => 0,
                            'analysis' => array(),
                        );
                    }
                    $keyphrases['focus']['keyphrase'] = $keywords;
                    if ( ! isset( $keyphrases['additional'] ) ) {
                        $keyphrases['additional'] = array();
                    }
                    $data['keyphrases'] = $keyphrases;
                }
            }
            if ( ! empty( $data ) ) {
                call_user_func( array( $model, 'savePost' ), $post_id, $data );
            }
        } catch ( \Throwable $e ) {
            return;
        }
    }

    /**
     * SSRF guard: refuse URLs that resolve to private, loopback, link-local,
     * or otherwise non-public addresses, and require http(s).
     *
     * Without this, callers could point download_url() at internal services
     * (http://localhost:6379, http://169.254.169.254/, intranet hosts, etc.)
     * and exfiltrate data via stored attachments.
     *
     * @param string $url
     * @return bool
     */
    private function is_safe_remote_url( $url ) {
        if ( ! is_string( $url ) || '' === $url ) {
            return false;
        }
        $parts = wp_parse_url( $url );
        if ( ! $parts || empty( $parts['scheme'] ) || empty( $parts['host'] ) ) {
            return false;
        }
        $scheme = strtolower( $parts['scheme'] );
        if ( ! in_array( $scheme, array( 'http', 'https' ), true ) ) {
            return false;
        }
        // Defer to WordPress's URL allowlist machinery if present.
        if ( function_exists( 'wp_http_validate_url' ) && false === wp_http_validate_url( $url ) ) {
            return false;
        }

        $host = $parts['host'];
        // If the host is a literal IP, validate it directly.
        if ( filter_var( $host, FILTER_VALIDATE_IP ) ) {
            return ! $this->is_shared_address( $host ) && false !== filter_var(
                $host,
                FILTER_VALIDATE_IP,
                FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE
            );
        }
        // Resolve and check every A and AAAA record. We need both — gethostbynamel
        // is IPv4-only, so a hostname that has an internal IPv6 address would
        // bypass an IPv4-only check.
        $ips = array();
        if ( function_exists( 'dns_get_record' ) ) {
            $records = @dns_get_record( $host, DNS_A | DNS_AAAA );
            if ( is_array( $records ) ) {
                foreach ( $records as $r ) {
                    if ( ! empty( $r['ip'] ) ) {
                        $ips[] = $r['ip'];      // A
                    }
                    if ( ! empty( $r['ipv6'] ) ) {
                        $ips[] = $r['ipv6'];    // AAAA
                    }
                }
            }
        }
        if ( empty( $ips ) && function_exists( 'gethostbynamel' ) ) {
            $resolved = @gethostbynamel( $host );
            if ( is_array( $resolved ) ) {
                $ips = $resolved;
            }
        }
        if ( empty( $ips ) ) {
            // Unable to resolve — fail closed.
            return false;
        }
        foreach ( $ips as $ip ) {
            if ( $this->is_shared_address( $ip ) ) {
                return false;
            }
            // FILTER_FLAG_NO_PRIV_RANGE blocks RFC1918 + IPv6 ULA (fc00::/7).
            // FILTER_FLAG_NO_RES_RANGE blocks loopback (127.0.0.0/8, ::1),
            // link-local (169.254.0.0/16, fe80::/10), and other reserved
            // ranges including 0.0.0.0/8 and IPv4-mapped IPv6.
            if ( false === filter_var(
                $ip,
                FILTER_VALIDATE_IP,
                FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE
            ) ) {
                return false;
            }
        }
        return true;
    }

    /**
     * Carrier-grade NAT space (100.64.0.0/10). PHP's filter flags do not cover
     * it, yet some clouds serve instance metadata from it.
     *
     * @param string $ip
     * @return bool
     */
    private function is_shared_address( $ip ) {
        $long = ip2long( $ip );
        return false !== $long && ( $long & 0xFFC00000 ) === 0x64400000;
    }

    /**
     * download_url() with the SSRF guard applied to every redirect as well.
     *
     * Checking only the first URL is not enough: a public host can redirect to
     * an internal one, and older WordPress versions do not treat link-local
     * addresses (cloud metadata) as unsafe.
     *
     * @param string $url URL that already passed is_safe_remote_url().
     * @return string|WP_Error Temp file path.
     */
    private function download_remote_file( $url ) {
        $guard = array( $this, 'reject_unsafe_redirect' );
        add_action( 'requests-requests.before_redirect', $guard );
        $tmp = download_url( $url );
        remove_action( 'requests-requests.before_redirect', $guard );
        return $tmp;
    }

    /**
     * Abort a redirect to a non-public address. WP_Http catches the exception
     * and returns it as a WP_Error. Public only because it is a hook callback.
     *
     * @param string $location Redirect target.
     */
    public function reject_unsafe_redirect( $location ) {
        if ( $this->is_safe_remote_url( $location ) ) {
            return;
        }
        $message = __( 'Refusing to follow redirect to a non-public address.', 'searchfit' );
        // Requests was namespaced in WordPress 6.2.
        if ( class_exists( '\WpOrg\Requests\Exception' ) ) {
            throw new \WpOrg\Requests\Exception( esc_html( $message ), 'searchfit.unsafe_redirect' );
        }
        throw new Requests_Exception( esc_html( $message ), 'searchfit.unsafe_redirect' );
    }

    /**
     * Meta keys that webhook callers must never write directly. Writing these
     * could lock posts (_edit_lock), forge revisions/audit fields, or hijack
     * the plugin's own bookkeeping.
     *
     * @param string $key
     * @return bool
     */
    private function is_protected_meta_key( $key ) {
        if ( ! is_string( $key ) || '' === $key ) {
            return true;
        }
        $lower = strtolower( $key );

        // Plugin-internal bookkeeping.
        if ( 0 === strpos( $lower, '_searchfit_' ) ) {
            return true;
        }

        // WordPress core internals (selective denylist of high-risk keys).
        $blocked = array(
            '_edit_lock',
            '_edit_last',
            '_wp_page_template',
            '_wp_old_slug',
            '_wp_old_date',
            '_wp_attached_file',
            '_wp_attachment_metadata',
            '_wp_attachment_image_alt',
            '_wp_trash_meta_status',
            '_wp_trash_meta_time',
            '_wp_desired_post_slug',
            '_thumbnail_id',
        );
        if ( in_array( $lower, $blocked, true ) ) {
            return true;
        }

        // Any other underscore-prefixed key is "hidden/protected" by WP convention.
        // Allow them only if they're explicitly opted in via the
        // `searchfit_allow_meta_key` filter.
        if ( 0 === strpos( $lower, '_' ) ) {
            return ! (bool) apply_filters( 'searchfit_allow_meta_key', false, $key );
        }

        return false;
    }

    /**
     * Apply caller-supplied custom meta with the protected-key denylist.
     */
    private function apply_custom_meta( $post_id, $meta ) {
        if ( ! $post_id || ! is_array( $meta ) || empty( $meta ) ) {
            return array();
        }
        $applied = array();
        foreach ( $meta as $key => $value ) {
            if ( ! is_string( $key ) || '' === $key ) {
                continue;
            }
            // Caller-supplied keys are normalized: underscore-prefixed keys are
            // checked against the denylist; everything else is namespaced.
            if ( 0 === strpos( $key, '_' ) ) {
                if ( $this->is_protected_meta_key( $key ) ) {
                    continue;
                }
                $meta_key = $key;
            } else {
                $meta_key = 'searchfit_' . sanitize_key( $key );
            }
            update_post_meta( $post_id, $meta_key, wp_slash( $value ) );
            $applied[] = $meta_key;
        }
        return $applied;
    }

    /**
     * Apply per-post hero-deduplication when the strip option is on AND this
     * call is providing a featured image.
     */
    private function maybe_strip_duplicate_hero( $content, $request ) {
        if ( ! get_option( 'searchfit_strip_duplicate_hero', false ) ) {
            return $content;
        }
        $has_hero = $request->get_param( 'featured_image' ) || $request->get_param( 'featured_image_url' );
        if ( ! $has_hero ) {
            return $content;
        }
        $content = $this->remove_first_h1( $content );
        $content = $this->remove_first_image( $content );
        return $content;
    }

    /**
     * Persist validated JSON-LD payloads as post meta for later <head> injection.
     */
    private function store_jsonld_for_post( $post_id, array $scripts ) {
        if ( ! $post_id ) {
            return;
        }
        if ( empty( $scripts ) ) {
            delete_post_meta( $post_id, '_searchfit_jsonld' );
            return;
        }
        // update_post_meta() strips backslashes. Without wp_slash() every \uXXXX,
        // \" and \n escape was destroyed, corrupting quotes and accents.
        update_post_meta( $post_id, '_searchfit_jsonld', wp_slash( $scripts ) );
    }

    /**
     * Output stored, validated JSON-LD in <head> on singular post views.
     *
     * The stored values came from json_decode + wp_json_encode; PHP's
     * json_encode escapes "/" as "\/" by default, so a payload of
     * `</script>` cannot break out of the surrounding tag.
     */
    public function emit_jsonld_in_head() {
        if ( ! is_singular( 'post' ) ) {
            return;
        }
        $post_id = get_the_ID();
        if ( ! $post_id ) {
            return;
        }
        $scripts = get_post_meta( $post_id, '_searchfit_jsonld', true );
        if ( empty( $scripts ) || ! is_array( $scripts ) ) {
            return;
        }
        echo "\n<!-- SearchFIT JSON-LD -->\n";
        foreach ( $scripts as $json ) {
            if ( ! is_string( $json ) || '' === $json ) {
                continue;
            }
            // $json is already a JSON-encoded string — it cannot contain
            // unescaped HTML thanks to PHP's default json_encode escaping.
            echo "<script type=\"application/ld+json\">" . $json . "</script>\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
        }
        echo "<!-- /SearchFIT JSON-LD -->\n";
    }

    /**
     * Hosts whose iframes we will trust on webhook-supplied content.
     * Strict allowlist — anything else is stripped.
     *
     * @return array<int,string>
     */
    private static function embed_iframe_host_allowlist() {
        $hosts = array(
            'www.youtube.com', 'youtube.com', 'youtu.be', 'www.youtube-nocookie.com', 'youtube-nocookie.com',
            'player.vimeo.com', 'vimeo.com',
            'w.soundcloud.com', 'soundcloud.com',
            'open.spotify.com',
            'embed.podcasts.apple.com',
            'www.dailymotion.com', 'dailymotion.com',
            'www.loom.com', 'loom.com',
            'www.tiktok.com',
        );
        return apply_filters( 'searchfit_embed_iframe_hosts', $hosts );
    }

    /**
     * Strip <iframe> tags whose src host isn't on the allowlist, and force
     * https on those that pass. Runs after KSES so it sees only KSES-allowed
     * attributes.
     */
    public static function enforce_iframe_host_allowlist( $content ) {
        if ( ! is_string( $content ) || false === stripos( $content, '<iframe' ) ) {
            return $content;
        }
        $allowed = self::embed_iframe_host_allowlist();
        return preg_replace_callback(
            '/<iframe\b[^>]*>(?:.*?<\/iframe>)?/is',
            function ( $m ) use ( $allowed ) {
                $tag = $m[0];
                // Walk whole attributes, so text that merely looks like a src
                // inside another attribute (title="src='...'") is not mistaken
                // for the real one.
                preg_match_all( '/\s([a-z][a-z0-9-]*)\s*=\s*("[^"]*"|\'[^\']*\')/i', $tag, $attrs, PREG_SET_ORDER | PREG_OFFSET_CAPTURE );
                $src = null;
                foreach ( $attrs as $attr ) {
                    if ( 'src' === strtolower( $attr[1][0] ) ) {
                        if ( null !== $src ) {
                            return ''; // Ambiguous: more than one src.
                        }
                        $src = $attr[2];
                    }
                }
                if ( null === $src ) {
                    return '';
                }
                $url  = substr( $src[0], 1, -1 );
                $host = wp_parse_url( $url, PHP_URL_HOST );
                if ( ! $host || false !== strpos( $url, '\\' ) || ! in_array( strtolower( $host ), $allowed, true ) ) {
                    return '';
                }
                $url = preg_replace( '#^http://#i', 'https://', $url );
                return substr_replace( $tag, '"' . esc_url( $url ) . '"', $src[1], strlen( $src[0] ) );
            },
            $content
        );
    }

    /**
     * Allow a tightly-scoped iframe element through KSES while we sanitize
     * webhook content. Only the attributes needed for common embeds are
     * permitted; src is further restricted by enforce_iframe_host_allowlist().
     */
    public static function allow_iframe_in_post_kses( $tags, $context ) {
        if ( 'post' !== $context ) {
            return $tags;
        }
        $tags['iframe'] = array(
            'src'             => true,
            'width'           => true,
            'height'          => true,
            'frameborder'     => true,
            'allow'           => true,
            'allowfullscreen' => true,
            'title'           => true,
            'loading'         => true,
            'referrerpolicy'  => true,
            'sandbox'         => true,
            'class'           => true,
            'style'           => true,
        );
        return $tags;
    }

    /**
     * Custom sanitize_callback for the `content` arg.
     *
     * Runs wp_kses_post with the iframe filter active, then enforces the
     * iframe host allowlist. Embeds are gated by the
     * `searchfit_allow_embeds` option (default off — opt-in).
     */
    public static function sanitize_post_content( $content ) {
        if ( ! is_string( $content ) ) {
            return '';
        }
        $allow_embeds = (bool) get_option( 'searchfit_allow_embeds', false );

        if ( $allow_embeds ) {
            add_filter( 'wp_kses_allowed_html', array( __CLASS__, 'allow_iframe_in_post_kses' ), 10, 2 );
        }
        $sanitized = wp_kses_post( $content );
        if ( $allow_embeds ) {
            remove_filter( 'wp_kses_allowed_html', array( __CLASS__, 'allow_iframe_in_post_kses' ), 10 );
            $sanitized = self::enforce_iframe_host_allowlist( $sanitized );
        }
        return $sanitized;
    }
}

// Initialize the webhook handler.
SearchFIT_Webhook::get_instance();
