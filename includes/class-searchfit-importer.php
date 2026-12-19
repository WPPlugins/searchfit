<?php
/**
 * SearchFIT Bulk CSV Importer
 *
 * Second ingestion mode for the plugin. Where SearchFIT_Webhook accepts an
 * incoming REST payload "as is", this class lets an administrator bulk-import a
 * SearchFIT content-export CSV from the admin screen.
 *
 * The CSV export ships one article per row with the columns:
 *   Title, Slug, Type, Status, Locale, Target Keyword, Meta Description,
 *   Word Count, Read Time (min), Article Score, Keyword Difficulty,
 *   Search Volume, Scheduled Date, Content
 *
 * The Content column is Markdown, so this class also contains a small,
 * self-contained Markdown → HTML converter (no external dependency). Two
 * content modes are supported:
 *   - 'markdown' : convert the SearchFIT Markdown to HTML (default).
 *   - 'raw'      : insert the Content column verbatim (still KSES-sanitized).
 *
 * Large imports are processed in AJAX batches so a run never hits
 * max_execution_time. The uploaded CSV is normalized to JSON once and stored
 * under uploads/searchfit-imports/, then each batch slices a window of rows.
 *
 * @package SearchFIT
 * @since   1.4.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Class SearchFIT_Importer
 *
 * @since 1.4.0
 */
class SearchFIT_Importer {

    /**
     * Instance of this class.
     *
     * @var SearchFIT_Importer
     */
    private static $instance = null;

    /**
     * Canonical CSV columns from the SearchFIT export.
     *
     * @var array<int,string>
     */
    private static $columns = array(
        'Title',
        'Slug',
        'Type',
        'Status',
        'Locale',
        'Target Keyword',
        'Meta Description',
        'Word Count',
        'Read Time (min)',
        'Article Score',
        'Keyword Difficulty',
        'Search Volume',
        'Scheduled Date',
        'Content',
    );

    /**
     * Get instance of this class.
     *
     * @return SearchFIT_Importer
     */
    public static function get_instance() {
        if ( null === self::$instance ) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    /**
     * Constructor. Wires the admin AJAX endpoints.
     */
    private function __construct() {
        add_action( 'wp_ajax_searchfit_import_upload', array( $this, 'ajax_upload' ) );
        add_action( 'wp_ajax_searchfit_import_batch', array( $this, 'ajax_batch' ) );
    }

    // -----------------------------------------------------------------------
    // AJAX endpoints
    // -----------------------------------------------------------------------

    /**
     * AJAX: receive the uploaded CSV, parse & normalize it to a JSON job file,
     * and return the job id + total row count. Nothing is imported here.
     */
    public function ajax_upload() {
        $this->verify_request();

        if ( empty( $_FILES['file'] ) || ! isset( $_FILES['file']['tmp_name'] ) ) {
            wp_send_json_error( array( 'message' => __( 'No file was uploaded.', 'searchfit' ) ) );
        }

        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- validated below.
        $tmp_name = $_FILES['file']['tmp_name'];
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
        $orig_name = isset( $_FILES['file']['name'] ) ? sanitize_file_name( wp_unslash( $_FILES['file']['name'] ) ) : 'upload.csv';
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
        $error = isset( $_FILES['file']['error'] ) ? (int) $_FILES['file']['error'] : UPLOAD_ERR_NO_FILE;

        if ( UPLOAD_ERR_OK !== $error || ! is_uploaded_file( $tmp_name ) ) {
            wp_send_json_error( array( 'message' => __( 'The upload did not complete. Please try again.', 'searchfit' ) ) );
        }

        $ext = strtolower( pathinfo( $orig_name, PATHINFO_EXTENSION ) );
        if ( 'csv' !== $ext ) {
            wp_send_json_error( array( 'message' => __( 'Please upload a .csv file exported from SearchFIT.', 'searchfit' ) ) );
        }

        $parsed = $this->parse_csv( $tmp_name );
        if ( is_wp_error( $parsed ) ) {
            wp_send_json_error( array( 'message' => $parsed->get_error_message() ) );
        }

        if ( empty( $parsed ) ) {
            wp_send_json_error( array( 'message' => __( 'The CSV contains no importable rows.', 'searchfit' ) ) );
        }

        $job_id = $this->store_job( $parsed );
        if ( is_wp_error( $job_id ) ) {
            wp_send_json_error( array( 'message' => $job_id->get_error_message() ) );
        }

        wp_send_json_success(
            array(
                'job_id'  => $job_id,
                'total'   => count( $parsed ),
                'preview' => $this->build_preview( $parsed ),
            )
        );
    }

    /**
     * Build a small, safe preview of the parsed rows for the admin to eyeball
     * before importing — so a wrong file is caught up front. Only the summary
     * columns are returned (never the full content), each sanitized for display.
     *
     * @param array $rows
     * @param int   $limit Maximum preview rows.
     * @return array{columns:array,rows:array}
     */
    private function build_preview( $rows, $limit = 8 ) {
        $columns = array( 'Title', 'Slug', 'Type', 'Status', 'Locale', 'Scheduled Date' );
        $out     = array();
        $slice   = array_slice( $rows, 0, $limit );
        foreach ( $slice as $row ) {
            $line = array();
            foreach ( $columns as $col ) {
                $value  = isset( $row[ $col ] ) ? (string) $row[ $col ] : '';
                $value  = sanitize_text_field( $value );
                // Keep titles readable but bounded in the preview table.
                $line[] = ( strlen( $value ) > 80 ) ? ( substr( $value, 0, 79 ) . "\xE2\x80\xA6" ) : $value;
            }
            $out[] = $line;
        }
        return array(
            'columns' => $columns,
            'rows'    => $out,
        );
    }

    /**
     * AJAX: import a single batch of rows from a stored job.
     */
    public function ajax_batch() {
        $this->verify_request();

        $job_id = isset( $_POST['job_id'] ) ? $this->sanitize_job_id( wp_unslash( $_POST['job_id'] ) ) : '';
        if ( '' === $job_id ) {
            wp_send_json_error( array( 'message' => __( 'Invalid import job.', 'searchfit' ) ) );
        }

        $rows = $this->load_job( $job_id );
        if ( is_wp_error( $rows ) ) {
            wp_send_json_error( array( 'message' => $rows->get_error_message() ) );
        }

        $total      = count( $rows );
        $offset     = isset( $_POST['offset'] ) ? absint( $_POST['offset'] ) : 0;
        $batch_size = isset( $_POST['batch_size'] ) ? absint( $_POST['batch_size'] ) : 10;
        $batch_size = max( 1, min( 25, $batch_size ) );

        // Category / tags come from the import panel's selectors, which are
        // populated from the site's own terms and pre-selected to the saved
        // Webhook Defaults. Nothing is hardcoded here: a missing key falls back
        // to the saved default, while an explicitly empty value is respected
        // (e.g. the admin choosing "None"/deselecting all tags).
        $category_id = isset( $_POST['category_id'] )
            ? absint( $_POST['category_id'] )
            : (int) get_option( 'searchfit_default_category', 0 );

        if ( isset( $_POST['tag_ids'] ) ) {
            $tag_ids = array_filter( array_map( 'absint', explode( ',', sanitize_text_field( wp_unslash( $_POST['tag_ids'] ) ) ) ) );
        } else {
            $default_tags = get_option( 'searchfit_default_tags', array() );
            $tag_ids      = is_array( $default_tags ) ? array_filter( array_map( 'absint', $default_tags ) ) : array();
        }

        $options = array(
            'content_mode'   => isset( $_POST['content_mode'] ) && 'raw' === $_POST['content_mode'] ? 'raw' : 'markdown',
            'status_mode'    => isset( $_POST['status_mode'] ) ? sanitize_key( wp_unslash( $_POST['status_mode'] ) ) : 'csv',
            'duplicate_mode' => isset( $_POST['duplicate_mode'] ) && 'skip' === $_POST['duplicate_mode'] ? 'skip' : 'update',
            'author_id'      => isset( $_POST['author_id'] ) ? absint( $_POST['author_id'] ) : 0,
            'category_id'    => $category_id,
            'tag_ids'        => array_values( $tag_ids ),
        );
        if ( ! in_array( $options['status_mode'], array( 'csv', 'draft', 'publish', 'pending' ), true ) ) {
            $options['status_mode'] = 'csv';
        }

        $results = array();
        $slice   = array_slice( $rows, $offset, $batch_size );
        foreach ( $slice as $i => $row ) {
            $results[] = $this->import_row( $row, $options, $offset + $i + 1 );
        }

        $next = $offset + count( $slice );
        $done = $next >= $total;
        if ( $done ) {
            $this->delete_job( $job_id );
        }

        wp_send_json_success(
            array(
                'processed' => $next,
                'total'     => $total,
                'done'      => $done,
                'results'   => $results,
            )
        );
    }

    // -----------------------------------------------------------------------
    // CSV parsing & job storage
    // -----------------------------------------------------------------------

    /**
     * Parse a SearchFIT export CSV into an array of associative rows keyed by
     * the canonical column names.
     *
     * The escape character is disabled (empty string) so backslashes inside
     * Markdown content don't corrupt field boundaries — the SearchFIT export is
     * RFC-4180 style (quotes doubled, no backslash escaping).
     *
     * @param string $path Absolute path to a readable CSV file.
     * @return array<int,array<string,string>>|WP_Error
     */
    private function parse_csv( $path ) {
        $handle = @fopen( $path, 'r' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
        if ( ! $handle ) {
            return new WP_Error( 'unreadable', __( 'Could not read the uploaded file.', 'searchfit' ) );
        }

        $header = fgetcsv( $handle, 0, ',', '"', '' );
        if ( ! is_array( $header ) ) {
            fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
            return new WP_Error( 'empty', __( 'The CSV file appears to be empty.', 'searchfit' ) );
        }

        // Strip a UTF-8 BOM from the first header cell if present.
        if ( isset( $header[0] ) ) {
            $header[0] = preg_replace( '/^\xEF\xBB\xBF/', '', $header[0] );
        }
        $header = array_map( 'trim', $header );

        // Require the two columns we cannot import without.
        if ( ! in_array( 'Title', $header, true ) || ! in_array( 'Content', $header, true ) ) {
            fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
            return new WP_Error(
                'bad_header',
                __( 'This does not look like a SearchFIT content export. Expected "Title" and "Content" columns.', 'searchfit' )
            );
        }

        $rows = array();
        while ( ( $data = fgetcsv( $handle, 0, ',', '"', '' ) ) !== false ) {
            // Skip fully blank lines.
            if ( 1 === count( $data ) && ( null === $data[0] || '' === trim( (string) $data[0] ) ) ) {
                continue;
            }
            $assoc = array();
            foreach ( $header as $idx => $col ) {
                $assoc[ $col ] = isset( $data[ $idx ] ) ? (string) $data[ $idx ] : '';
            }
            // A row with neither title nor content is noise.
            if ( '' === trim( $assoc['Title'] ) && '' === trim( $assoc['Content'] ) ) {
                continue;
            }
            $rows[] = $assoc;
        }
        fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose

        return $rows;
    }

    /**
     * Directory used to hold in-flight import jobs. Created on demand with an
     * index.php guard so the raw JSON is never directory-listed.
     *
     * @return array{dir:string,url:string}|WP_Error
     */
    private function jobs_dir() {
        $uploads = wp_upload_dir();
        if ( ! empty( $uploads['error'] ) ) {
            return new WP_Error( 'uploads', $uploads['error'] );
        }
        $dir = trailingslashit( $uploads['basedir'] ) . 'searchfit-imports';
        if ( ! wp_mkdir_p( $dir ) ) {
            return new WP_Error( 'mkdir', __( 'Could not create the import working directory.', 'searchfit' ) );
        }
        $index = trailingslashit( $dir ) . 'index.php';
        if ( ! file_exists( $index ) ) {
            @file_put_contents( $index, "<?php\n// Silence is golden.\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions
        }
        return array( 'dir' => $dir );
    }

    /**
     * Persist parsed rows as a JSON job file. Returns the job id (a hex token).
     *
     * @param array $rows Parsed rows.
     * @return string|WP_Error
     */
    private function store_job( $rows ) {
        $dir = $this->jobs_dir();
        if ( is_wp_error( $dir ) ) {
            return $dir;
        }
        $this->delete_stale_jobs( $dir['dir'] );
        $job_id = bin2hex( random_bytes( 16 ) );
        $file   = trailingslashit( $dir['dir'] ) . 'job-' . $job_id . '.json';
        $json   = wp_json_encode( $rows );
        if ( false === $json ) {
            return new WP_Error( 'encode', __( 'Could not prepare the import job.', 'searchfit' ) );
        }
        if ( false === @file_put_contents( $file, $json ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions
            return new WP_Error( 'write', __( 'Could not save the import job to disk.', 'searchfit' ) );
        }
        return $job_id;
    }

    /**
     * Remove job files from imports that were previewed but never finished, so
     * unpublished content does not linger in the uploads folder.
     *
     * @param string $dir Jobs directory.
     */
    private function delete_stale_jobs( $dir ) {
        $files = glob( trailingslashit( $dir ) . 'job-*.json' );
        if ( ! is_array( $files ) ) {
            return;
        }
        foreach ( $files as $file ) {
            if ( is_file( $file ) && filemtime( $file ) < time() - DAY_IN_SECONDS ) {
                wp_delete_file( $file );
            }
        }
    }

    /**
     * Load a stored job's rows.
     *
     * @param string $job_id
     * @return array|WP_Error
     */
    private function load_job( $job_id ) {
        $dir = $this->jobs_dir();
        if ( is_wp_error( $dir ) ) {
            return $dir;
        }
        $file = trailingslashit( $dir['dir'] ) . 'job-' . $job_id . '.json';
        if ( ! file_exists( $file ) ) {
            return new WP_Error( 'missing', __( 'This import session has expired. Please upload the file again.', 'searchfit' ) );
        }
        $json = file_get_contents( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions
        $rows = json_decode( $json, true );
        if ( ! is_array( $rows ) ) {
            return new WP_Error( 'corrupt', __( 'The import session is corrupt. Please upload the file again.', 'searchfit' ) );
        }
        return $rows;
    }

    /**
     * Remove a completed job file.
     *
     * @param string $job_id
     */
    private function delete_job( $job_id ) {
        $dir = $this->jobs_dir();
        if ( is_wp_error( $dir ) ) {
            return;
        }
        $file = trailingslashit( $dir['dir'] ) . 'job-' . $job_id . '.json';
        if ( file_exists( $file ) ) {
            wp_delete_file( $file );
        }
    }

    // -----------------------------------------------------------------------
    // Row import
    // -----------------------------------------------------------------------

    /**
     * Import a single CSV row into a post.
     *
     * @param array<string,string> $row     Associative row.
     * @param array                $options Import options.
     * @param int                  $line    1-based row number for reporting.
     * @return array Result descriptor.
     */
    private function import_row( $row, $options, $line ) {
        $title = isset( $row['Title'] ) ? sanitize_text_field( $row['Title'] ) : '';
        if ( '' === $title ) {
            return $this->row_result( $line, 'error', 0, '', __( 'Row skipped: missing title.', 'searchfit' ) );
        }

        $webhook = class_exists( 'SearchFIT_Webhook' ) ? SearchFIT_Webhook::get_instance() : null;

        $slug          = isset( $row['Slug'] ) ? sanitize_title( $row['Slug'] ) : '';
        $raw_content   = isset( $row['Content'] ) ? (string) $row['Content'] : '';
        $meta_desc     = isset( $row['Meta Description'] ) ? sanitize_textarea_field( $row['Meta Description'] ) : '';
        $keyword       = isset( $row['Target Keyword'] ) ? sanitize_text_field( $row['Target Keyword'] ) : '';
        $locale        = isset( $row['Locale'] ) ? sanitize_text_field( $row['Locale'] ) : '';
        $scheduled_raw = isset( $row['Scheduled Date'] ) ? trim( $row['Scheduled Date'] ) : '';

        // Content: convert Markdown (default) or take the column verbatim, then
        // run it through the same KSES + normalization the webhook uses.
        if ( 'raw' === $options['content_mode'] ) {
            $content = $raw_content;
        } else {
            $content = self::markdown_to_html( $raw_content );
        }
        $content = SearchFIT_Webhook::sanitize_post_content( $content );
        if ( $webhook ) {
            $content = $webhook->normalize_html( $content );
        }

        // Resolve status + scheduled date.
        $csv_status  = isset( $row['Status'] ) ? strtolower( trim( $row['Status'] ) ) : '';
        $status_plan = $this->resolve_status( $csv_status, $options['status_mode'], $scheduled_raw );

        // Duplicate handling by slug.
        $existing_id = 0;
        if ( '' !== $slug && $webhook ) {
            $existing_id = $webhook->find_post_id_by_slug( $slug );
        }
        if ( $existing_id > 0 && 'skip' === $options['duplicate_mode'] ) {
            return $this->row_result( $line, 'skipped', $existing_id, $title, __( 'Skipped: a post with this slug already exists.', 'searchfit' ) );
        }
        $is_update = ( $existing_id > 0 );

        // Author: explicit option > existing author (on update) > default author.
        $author_id = $options['author_id'];
        if ( empty( $author_id ) ) {
            if ( $is_update ) {
                $author_id = (int) get_post_field( 'post_author', $existing_id );
            }
            if ( empty( $author_id ) ) {
                $author_id = $this->default_author_id();
            }
        }

        $post_data = array(
            'post_title'   => $title,
            'post_content' => $content,
            'post_status'  => $status_plan['status'],
            'post_type'    => 'post',
            'post_author'  => $author_id,
        );
        if ( '' !== $slug ) {
            $post_data['post_name'] = $slug;
        }
        if ( ! empty( $status_plan['post_date'] ) ) {
            $post_data['post_date']     = $status_plan['post_date'];
            $post_data['post_date_gmt'] = get_gmt_from_date( $status_plan['post_date'] );
            // Without this, wp_update_post() discards the date of a post that was
            // a draft and a re-imported "scheduled" row goes live immediately.
            $post_data['edit_date']     = true;
        }

        if ( $is_update ) {
            $post_data['ID'] = $existing_id;
        }
        $post_id = SearchFIT_Webhook::save_post( $post_data );

        if ( is_wp_error( $post_id ) ) {
            return $this->row_result( $line, 'error', 0, $title, $post_id->get_error_message() );
        }
        $post_id = (int) $post_id;

        // SEO meta sync (Yoast / Rank Math / SEOPress / AIOSEO).
        if ( $webhook && ( '' !== $meta_desc || '' !== $keyword ) ) {
            $webhook->update_seo_meta( $post_id, $title, $meta_desc, $keyword );
        }

        // Language from Locale (e.g. "en-US" → "en") via Polylang / WPML.
        if ( $webhook && '' !== $locale ) {
            $webhook->set_post_language( $post_id, $this->normalize_locale( $locale ) );
        }

        // Apply the category / tags chosen in the import panel — only on create,
        // mirroring the webhook (an update never clobbers an existing post's
        // terms). Values are validated against the taxonomy before use.
        if ( ! $is_update ) {
            $this->apply_terms( $post_id, $options['category_id'], $options['tag_ids'] );
        }

        // Store the analytical columns as SearchFIT meta so nothing is lost.
        $this->store_export_meta( $post_id, $row );

        // Provenance markers.
        if ( ! $is_update ) {
            update_post_meta( $post_id, '_searchfit_imported', true );
            update_post_meta( $post_id, '_searchfit_imported_at', current_time( 'mysql' ) );
        } else {
            update_post_meta( $post_id, '_searchfit_import_updated_at', current_time( 'mysql' ) );
        }

        return $this->row_result(
            $line,
            $is_update ? 'updated' : 'created',
            $post_id,
            $title,
            ''
        );
    }

    /**
     * Decide the final post status and (for scheduled posts) the post date.
     *
     * @param string $csv_status  Lower-cased Status column value.
     * @param string $status_mode 'csv' or a forced status.
     * @param string $scheduled   Scheduled Date column value.
     * @return array{status:string,post_date:string}
     */
    private function resolve_status( $csv_status, $status_mode, $scheduled ) {
        $out = array(
            'status'    => 'draft',
            'post_date' => '',
        );

        // Forced override wins.
        if ( in_array( $status_mode, array( 'draft', 'publish', 'pending' ), true ) ) {
            $out['status'] = $status_mode;
            // Even when forcing publish, keep the scheduled date as the post date
            // if it parses, so the timeline is preserved.
            $ts = $this->parse_scheduled_date( $scheduled );
            if ( 'publish' === $status_mode && $ts ) {
                $out['post_date'] = get_date_from_gmt( gmdate( 'Y-m-d H:i:s', $ts ) );
            }
            return $out;
        }

        // Map the CSV status.
        switch ( $csv_status ) {
            case 'published':
            case 'publish':
                $out['status'] = 'publish';
                $ts            = $this->parse_scheduled_date( $scheduled );
                if ( $ts ) {
                    $out['post_date'] = get_date_from_gmt( gmdate( 'Y-m-d H:i:s', $ts ) );
                }
                break;

            case 'pending':
                $out['status'] = 'pending';
                break;

            case 'scheduled':
                $ts = $this->parse_scheduled_date( $scheduled );
                if ( $ts && $ts > time() ) {
                    // Genuinely in the future → a real WP scheduled post.
                    $out['status']    = 'future';
                    $out['post_date'] = get_date_from_gmt( gmdate( 'Y-m-d H:i:s', $ts ) );
                } elseif ( $ts ) {
                    // Scheduled in the past → publish at that date.
                    $out['status']    = 'publish';
                    $out['post_date'] = get_date_from_gmt( gmdate( 'Y-m-d H:i:s', $ts ) );
                } else {
                    $out['status'] = 'draft';
                }
                break;

            case 'draft':
            default:
                $out['status'] = 'draft';
                break;
        }

        return $out;
    }

    /**
     * Parse a Scheduled Date into a Unix timestamp.
     *
     * A value carrying its own offset ("2026-01-05T09:00:00Z") is that exact
     * instant; a bare date/time is read in the site's timezone.
     *
     * @param string $value
     * @return int|false
     */
    private function parse_scheduled_date( $value ) {
        if ( '' === trim( (string) $value ) ) {
            return false;
        }
        if ( function_exists( 'wp_timezone' ) ) {
            $timezone = wp_timezone();
        } else {
            // WordPress < 5.3.
            $name     = get_option( 'timezone_string' );
            $offset   = (float) get_option( 'gmt_offset', 0 );
            $minutes  = (int) round( abs( $offset ) * 60 );
            $timezone = new DateTimeZone( $name ? $name : sprintf( '%s%02d:%02d', $offset < 0 ? '-' : '+', intdiv( $minutes, 60 ), $minutes % 60 ) );
        }
        $date = date_create( $value, $timezone );
        return $date ? $date->getTimestamp() : false;
    }

    /**
     * Persist the SearchFIT analytical columns as post meta.
     *
     * @param int   $post_id
     * @param array $row
     */
    private function store_export_meta( $post_id, $row ) {
        $map = array(
            'Type'               => 'searchfit_type',
            'Locale'             => 'searchfit_locale',
            'Target Keyword'     => 'searchfit_target_keyword',
            'Word Count'         => 'searchfit_word_count',
            'Read Time (min)'    => 'searchfit_read_time',
            'Article Score'      => 'searchfit_article_score',
            'Keyword Difficulty' => 'searchfit_keyword_difficulty',
            'Search Volume'      => 'searchfit_search_volume',
            'Scheduled Date'     => 'searchfit_scheduled_date',
        );
        foreach ( $map as $col => $meta_key ) {
            if ( ! isset( $row[ $col ] ) || '' === trim( (string) $row[ $col ] ) ) {
                continue;
            }
            update_post_meta( $post_id, $meta_key, wp_slash( sanitize_text_field( $row[ $col ] ) ) );
        }
    }

    /**
     * Apply a category and a set of tags to a freshly created post. Both are
     * validated against their taxonomy; invalid term ids are dropped.
     *
     * @param int   $post_id
     * @param int   $category_id 0 for none.
     * @param array $tag_ids     Tag term ids.
     */
    private function apply_terms( $post_id, $category_id, $tag_ids ) {
        if ( $category_id > 0 && term_exists( $category_id, 'category' ) ) {
            wp_set_post_categories( $post_id, array( $category_id ) );
        }

        $valid = array();
        foreach ( (array) $tag_ids as $tag_id ) {
            $tag_id = (int) $tag_id;
            if ( $tag_id > 0 && term_exists( $tag_id, 'post_tag' ) ) {
                $valid[] = $tag_id;
            }
        }
        if ( ! empty( $valid ) ) {
            wp_set_post_tags( $post_id, $valid );
        }
    }

    /**
     * Resolve the default author id (option → first administrator → 1).
     *
     * @return int
     */
    private function default_author_id() {
        $default_author = (int) get_option( 'searchfit_default_author', 0 );
        if ( $default_author > 0 && get_user_by( 'id', $default_author ) ) {
            return $default_author;
        }
        $admins = get_users(
            array(
                'role'    => 'administrator',
                'number'  => 1,
                'orderby' => 'ID',
                'order'   => 'ASC',
            )
        );
        if ( ! empty( $admins ) ) {
            return (int) $admins[0]->ID;
        }
        return 1;
    }

    /**
     * Turn a full locale ("en-US") into a language slug ("en") for Polylang/WPML.
     *
     * @param string $locale
     * @return string
     */
    private function normalize_locale( $locale ) {
        $locale = str_replace( '_', '-', trim( $locale ) );
        $parts  = explode( '-', $locale );
        return strtolower( $parts[0] );
    }

    /**
     * Build a per-row result descriptor for the JSON response.
     *
     * @param int    $line
     * @param string $status  created|updated|skipped|error
     * @param int    $post_id
     * @param string $title
     * @param string $message
     * @return array
     */
    private function row_result( $line, $status, $post_id, $title, $message ) {
        return array(
            'line'     => (int) $line,
            'status'   => $status,
            'post_id'  => (int) $post_id,
            'title'    => $title,
            'edit_url' => $post_id ? get_edit_post_link( $post_id, 'raw' ) : '',
            'message'  => $message,
        );
    }

    /**
     * Shared request guard for the AJAX endpoints: nonce + capability.
     */
    private function verify_request() {
        if ( ! check_ajax_referer( 'searchfit_import', 'nonce', false ) ) {
            wp_send_json_error( array( 'message' => __( 'Security check failed. Please reload the page.', 'searchfit' ) ), 403 );
        }
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( array( 'message' => __( 'You do not have permission to import content.', 'searchfit' ) ), 403 );
        }
    }

    /**
     * Sanitize a job id to a bare hex token (defends load/delete against any
     * path traversal — only [0-9a-f] survive).
     *
     * @param string $id
     * @return string
     */
    private function sanitize_job_id( $id ) {
        $id = preg_replace( '/[^a-f0-9]/', '', strtolower( (string) $id ) );
        return ( strlen( $id ) === 32 ) ? $id : '';
    }

    // -----------------------------------------------------------------------
    // Markdown → HTML
    // -----------------------------------------------------------------------

    /**
     * Convert the SearchFIT Markdown content to HTML.
     *
     * This is a deliberately small, dependency-free converter tuned for the
     * SearchFIT export (ATX headings, links, images, bold/italic, inline code,
     * fenced code, blockquotes, ordered/unordered lists incl. GitHub task
     * lists, horizontal rules, and simple pipe tables). Output is later passed
     * through wp_kses_post, so this never needs to defend against unsafe HTML.
     *
     * @param string $md
     * @return string
     */
    public static function markdown_to_html( $md ) {
        if ( ! is_string( $md ) || '' === trim( $md ) ) {
            return '';
        }

        // Normalize newlines.
        $md    = str_replace( array( "\r\n", "\r" ), "\n", $md );
        $lines = explode( "\n", $md );

        $html    = array();
        $count   = count( $lines );
        $i       = 0;

        while ( $i < $count ) {
            $line = $lines[ $i ];

            // Fenced code block.
            if ( preg_match( '/^\s*```(.*)$/', $line, $m ) ) {
                $lang = trim( $m[1] );
                $buf  = array();
                $i++;
                while ( $i < $count && ! preg_match( '/^\s*```\s*$/', $lines[ $i ] ) ) {
                    $buf[] = $lines[ $i ];
                    $i++;
                }
                $i++; // Skip closing fence.
                $class = $lang ? ' class="language-' . preg_replace( '/[^a-z0-9_-]/i', '', $lang ) . '"' : '';
                $html[] = '<pre><code' . $class . '>' . htmlspecialchars( implode( "\n", $buf ), ENT_QUOTES ) . '</code></pre>';
                continue;
            }

            // Blank line.
            if ( '' === trim( $line ) ) {
                $i++;
                continue;
            }

            // ATX heading.
            if ( preg_match( '/^(#{1,6})\s+(.*?)\s*#*\s*$/', $line, $m ) ) {
                $level  = strlen( $m[1] );
                $html[] = '<h' . $level . '>' . self::inline( $m[2] ) . '</h' . $level . '>';
                $i++;
                continue;
            }

            // Horizontal rule.
            if ( preg_match( '/^\s*([-*_])(\s*\1){2,}\s*$/', $line ) ) {
                $html[] = '<hr />';
                $i++;
                continue;
            }

            // Blockquote (one or more consecutive `>` lines).
            if ( preg_match( '/^\s*>\s?(.*)$/', $line ) ) {
                $buf = array();
                while ( $i < $count && preg_match( '/^\s*>\s?(.*)$/', $lines[ $i ], $qm ) ) {
                    $buf[] = $qm[1];
                    $i++;
                }
                $html[] = '<blockquote>' . self::blocks( implode( "\n", $buf ) ) . '</blockquote>';
                continue;
            }

            // Table (a header row of pipes followed by a separator row).
            if ( false !== strpos( $line, '|' ) && isset( $lines[ $i + 1 ] )
                && preg_match( '/^\s*\|?[\s:|-]+\|?\s*$/', $lines[ $i + 1 ] )
                && false !== strpos( $lines[ $i + 1 ], '-' ) ) {
                $table = self::consume_table( $lines, $i, $count );
                if ( '' !== $table ) {
                    $html[] = $table;
                    continue;
                }
            }

            // Unordered / task list.
            if ( preg_match( '/^\s*[-*+]\s+/', $line ) ) {
                $items = array();
                while ( $i < $count && preg_match( '/^\s*[-*+]\s+(.*)$/', $lines[ $i ], $lm ) ) {
                    $items[] = self::list_item( $lm[1] );
                    $i++;
                }
                $html[] = '<ul>' . implode( '', $items ) . '</ul>';
                continue;
            }

            // Ordered list.
            if ( preg_match( '/^\s*\d+\.\s+/', $line ) ) {
                $items = array();
                while ( $i < $count && preg_match( '/^\s*\d+\.\s+(.*)$/', $lines[ $i ], $lm ) ) {
                    $items[] = '<li>' . self::inline( $lm[1] ) . '</li>';
                    $i++;
                }
                $html[] = '<ol>' . implode( '', $items ) . '</ol>';
                continue;
            }

            // Paragraph: gather consecutive non-blank, non-structural lines.
            $buf = array();
            while ( $i < $count && '' !== trim( $lines[ $i ] ) && ! self::is_block_start( $lines[ $i ] ) ) {
                $buf[] = trim( $lines[ $i ] );
                $i++;
            }
            if ( ! empty( $buf ) ) {
                $html[] = '<p>' . self::inline( implode( ' ', $buf ) ) . '</p>';
            }
        }

        return implode( "\n", $html );
    }

    /**
     * Whether a line begins a non-paragraph block (used to terminate paragraphs).
     *
     * @param string $line
     * @return bool
     */
    private static function is_block_start( $line ) {
        return (bool) preg_match( '/^\s*(#{1,6}\s|>|[-*+]\s|\d+\.\s|```|([-*_])(\s*\2){2,}\s*$)/', $line );
    }

    /**
     * Render a single list item, honoring GitHub task-list checkboxes.
     *
     * @param string $text
     * @return string
     */
    private static function list_item( $text ) {
        if ( preg_match( '/^\[([ xX])\]\s+(.*)$/', $text, $m ) ) {
            // A Unicode box (☑ / ☐) is used rather than an <input> element:
            // wp_kses_post strips <input>, so the character survives sanitization
            // and needs no front-end CSS to render.
            $box = ( 'x' === strtolower( $m[1] ) ) ? "\xE2\x98\x91" : "\xE2\x98\x90";
            return '<li class="searchfit-task">' . $box . ' ' . self::inline( $m[2] ) . '</li>';
        }
        return '<li>' . self::inline( $text ) . '</li>';
    }

    /**
     * Convert a chunk of Markdown that may contain multiple blocks (used inside
     * blockquotes).
     *
     * @param string $md
     * @return string
     */
    private static function blocks( $md ) {
        return self::markdown_to_html( $md );
    }

    /**
     * Consume and render a pipe table starting at $lines[$i]. Advances $i past
     * the table. Returns '' if it doesn't parse as a table.
     *
     * @param array $lines
     * @param int   $i     Passed by reference.
     * @param int   $count
     * @return string
     */
    private static function consume_table( $lines, &$i, $count ) {
        $split = static function ( $row ) {
            $row = trim( $row );
            $row = preg_replace( '/^\||\|$/', '', $row );
            return array_map( 'trim', explode( '|', $row ) );
        };

        $headers = $split( $lines[ $i ] );
        $i      += 2; // Skip header + separator.

        $body = array();
        while ( $i < $count && false !== strpos( $lines[ $i ], '|' ) && '' !== trim( $lines[ $i ] ) ) {
            $body[] = $split( $lines[ $i ] );
            $i++;
        }

        $html = '<table><thead><tr>';
        foreach ( $headers as $h ) {
            $html .= '<th>' . self::inline( $h ) . '</th>';
        }
        $html .= '</tr></thead><tbody>';
        foreach ( $body as $cells ) {
            $html .= '<tr>';
            foreach ( $cells as $c ) {
                $html .= '<td>' . self::inline( $c ) . '</td>';
            }
            $html .= '</tr>';
        }
        $html .= '</tbody></table>';
        return $html;
    }

    /**
     * Inline Markdown → HTML: code spans, images, links, bold, italic,
     * strikethrough. Code spans are extracted first so their contents are not
     * re-processed.
     *
     * @param string $text
     * @return string
     */
    private static function inline( $text ) {
        $codes = array();
        // Protect inline code spans.
        $text = preg_replace_callback(
            '/`([^`]+)`/',
            static function ( $m ) use ( &$codes ) {
                $token           = "\x02" . count( $codes ) . "\x03";
                $codes[ $token ] = '<code>' . htmlspecialchars( $m[1], ENT_QUOTES ) . '</code>';
                return $token;
            },
            $text
        );

        // Images: ![alt](url) — before links.
        $text = preg_replace_callback(
            '/!\[([^\]]*)\]\(([^)\s]+)(?:\s+"[^"]*")?\)/',
            static function ( $m ) {
                return '<img src="' . esc_url( $m[2] ) . '" alt="' . esc_attr( $m[1] ) . '" />';
            },
            $text
        );

        // Links: [text](url).
        $text = preg_replace_callback(
            '/\[([^\]]+)\]\(([^)\s]+)(?:\s+"([^"]*)")?\)/',
            static function ( $m ) {
                $title = isset( $m[3] ) && '' !== $m[3] ? ' title="' . esc_attr( $m[3] ) . '"' : '';
                return '<a href="' . esc_url( $m[2] ) . '"' . $title . '>' . $m[1] . '</a>';
            },
            $text
        );

        // Bold then italic (bold first to avoid ** being eaten as two *).
        $text = preg_replace( '/\*\*([^*]+)\*\*/', '<strong>$1</strong>', $text );
        $text = preg_replace( '/__([^_]+)__/', '<strong>$1</strong>', $text );
        $text = preg_replace( '/(?<!\*)\*([^*\n]+)\*(?!\*)/', '<em>$1</em>', $text );
        $text = preg_replace( '/(?<!_)_([^_\n]+)_(?!_)/', '<em>$1</em>', $text );

        // Strikethrough.
        $text = preg_replace( '/~~([^~]+)~~/', '<del>$1</del>', $text );

        // Restore code spans.
        if ( ! empty( $codes ) ) {
            $text = strtr( $text, $codes );
        }

        return $text;
    }
}
