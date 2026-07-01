/**
 * SearchFIT Admin JavaScript
 *
 * @package SearchFIT
 * @since   1.0.0
 */

( function( $ ) {
    'use strict';

    $( document ).ready( function() {

        // API Documentation Sheet.
        var $sheet = $( '#searchfit-api-docs-sheet' );
        var $body = $( 'body' );

        // Open sheet.
        $( '#searchfit-api-docs-trigger' ).on( 'click', function() {
            $sheet.addClass( 'open' );
            $body.addClass( 'searchfit-sheet-open' );
        } );

        // Close sheet - close button.
        $( '.searchfit-sheet-close' ).on( 'click', function() {
            $sheet.removeClass( 'open' );
            $body.removeClass( 'searchfit-sheet-open' );
        } );

        // Close sheet - backdrop click.
        $( '.searchfit-sheet-backdrop' ).on( 'click', function() {
            $sheet.removeClass( 'open' );
            $body.removeClass( 'searchfit-sheet-open' );
        } );

        // Close sheet - Escape key.
        $( document ).on( 'keydown', function( e ) {
            if ( 'Escape' === e.key && $sheet.hasClass( 'open' ) ) {
                $sheet.removeClass( 'open' );
                $body.removeClass( 'searchfit-sheet-open' );
            }
        } );

        // Copy to clipboard functionality.
        $( '.searchfit-copy-btn' ).on( 'click', function() {
            var $btn = $( this );
            var targetId = $btn.data( 'copy-target' );
            var $input = $( '#' + targetId );
            var textToCopy = $input.val();

            // Use modern clipboard API if available.
            if ( navigator.clipboard && navigator.clipboard.writeText ) {
                navigator.clipboard.writeText( textToCopy ).then( function() {
                    showCopyFeedback( $btn );
                } ).catch( function() {
                    fallbackCopy( $input, $btn );
                } );
            } else {
                fallbackCopy( $input, $btn );
            }
        } );

        /**
         * Fallback copy method for older browsers.
         *
         * @param {jQuery} $input The input element.
         * @param {jQuery} $btn   The button element.
         */
        function fallbackCopy( $input, $btn ) {
            var wasReadonly = $input.prop( 'readonly' );
            $input.prop( 'readonly', false );
            $input.select();

            try {
                document.execCommand( 'copy' );
                showCopyFeedback( $btn );
            } catch ( err ) {
                if ( 'undefined' !== typeof searchfitAdmin && searchfitAdmin.i18n ) {
                    alert( searchfitAdmin.i18n.copyFailed ); // eslint-disable-line no-alert
                }
            }

            $input.prop( 'readonly', wasReadonly );
            $input.blur();
        }

        /**
         * Show copy feedback tooltip.
         *
         * @param {jQuery} $btn The button element.
         */
        function showCopyFeedback( $btn ) {
            $btn.addClass( 'copied' );

            setTimeout( function() {
                $btn.removeClass( 'copied' );
            }, 2000 );
        }

        // Regenerate API key functionality.
        $( '#searchfit-regenerate-api-key' ).on( 'click', function() {
            var $btn = $( this );

            // Check if searchfitAdmin is available.
            if ( 'undefined' === typeof searchfitAdmin ) {
                return;
            }

            // Confirm action.
            var confirmMessage = searchfitAdmin.i18n ? searchfitAdmin.i18n.regenerateConfirm : 'Are you sure you want to regenerate the API key?';
            if ( ! confirm( confirmMessage ) ) { // eslint-disable-line no-alert
                return;
            }

            // Disable button and show loading state.
            var originalText = $btn.html();
            var regeneratingText = searchfitAdmin.i18n ? searchfitAdmin.i18n.regenerating : 'Regenerating...';
            $btn.prop( 'disabled', true ).text( regeneratingText );

            // Make AJAX request.
            $.ajax( {
                url: searchfitAdmin.ajaxUrl,
                type: 'POST',
                data: {
                    action: 'searchfit_regenerate_api_key',
                    nonce: searchfitAdmin.nonce
                },
                success: function( response ) {
                    if ( response.success ) {
                        // Update the API key input.
                        $( '#searchfit_webhook_api_key' ).val( response.data.api_key );

                        // Show success feedback.
                        $btn.text( 'Done!' );

                        setTimeout( function() {
                            $btn.prop( 'disabled', false ).html( originalText );
                        }, 2000 );
                    } else {
                        var errorMsg = searchfitAdmin.i18n ? searchfitAdmin.i18n.regenerateError : 'Failed to regenerate API key.';
                        alert( response.data && response.data.message ? response.data.message : errorMsg ); // eslint-disable-line no-alert
                        $btn.prop( 'disabled', false ).html( originalText );
                    }
                },
                error: function() {
                    var errorMsg = searchfitAdmin.i18n ? searchfitAdmin.i18n.regenerateError : 'Failed to regenerate API key.';
                    alert( errorMsg ); // eslint-disable-line no-alert
                    $btn.prop( 'disabled', false ).html( originalText );
                }
            } );
        } );

        // ------------------------------------------------------------------
        // Bulk CSV Import
        // ------------------------------------------------------------------
        ( function initImport() {
            var $dropzone = $( '#searchfit-dropzone' );
            if ( ! $dropzone.length || 'undefined' === typeof searchfitAdmin ) {
                return;
            }

            var $file        = $( '#searchfit-import-file' );
            var $filename    = $( '#searchfit-dropzone-filename' );
            var $start       = $( '#searchfit-import-start' );
            var $progress    = $( '#searchfit-import-progress' );
            var $bar         = $( '#searchfit-progress-bar' );
            var $status      = $( '#searchfit-progress-status' );
            var $summary     = $( '#searchfit-import-summary' );
            var $notice      = $( '#searchfit-import-notice' );
            var $preview     = $( '#searchfit-import-preview' );
            var $previewHead = $( '#searchfit-preview-head-row' );
            var $previewBody = $( '#searchfit-preview-body' );
            var $previewCount = $( '#searchfit-preview-count' );
            var i18n         = searchfitAdmin.i18n || {};
            var batchSize    = parseInt( searchfitAdmin.importBatch, 10 ) || 10;

            // The parsed job — set once the dropped CSV is analyzed, reused by
            // "Start Import" so the file is only uploaded/parsed once.
            var job = { id: '', total: 0 };

            function t( key, fallback ) {
                return i18n[ key ] ? i18n[ key ] : fallback;
            }

            function resetProgress() {
                $notice.removeClass( 'is-active' ).text( '' );
                $summary.removeClass( 'is-active' ).empty();
                $progress.removeClass( 'is-active' );
                $bar.css( 'width', '0%' );
                $status.text( '' );
            }

            function resetAll() {
                resetProgress();
                job = { id: '', total: 0 };
                $preview.removeClass( 'is-active' );
                $previewHead.empty();
                $previewBody.empty();
                $previewCount.text( '' );
                $start.prop( 'disabled', true );
            }

            function showError( message ) {
                $notice.addClass( 'is-active' ).text( message || t( 'importError', 'Import failed. Please try again.' ) );
            }

            // A file was chosen/dropped: upload + parse immediately so we can
            // show a preview before the admin commits to importing.
            function pickFile( file ) {
                if ( ! file ) {
                    return;
                }
                var name = file.name || '';
                if ( ! /\.csv$/i.test( name ) ) {
                    showError( t( 'importChoose', 'Choose a SearchFIT CSV export to import.' ) );
                    return;
                }
                resetAll();
                $filename.text( name );
                analyze( file );
            }

            function analyze( file ) {
                $progress.addClass( 'is-active' );
                $status.text( t( 'importUploading', 'Uploading and reading CSV…' ) );

                var fd = new FormData();
                fd.append( 'action', 'searchfit_import_upload' );
                fd.append( 'nonce', searchfitAdmin.importNonce );
                fd.append( 'file', file );

                $.ajax( {
                    url: searchfitAdmin.ajaxUrl,
                    type: 'POST',
                    data: fd,
                    processData: false,
                    contentType: false,
                    success: function( response ) {
                        if ( response && response.success && response.data && response.data.job_id ) {
                            job.id = response.data.job_id;
                            job.total = response.data.total;
                            renderPreview( response.data.preview, response.data.total );
                            $progress.removeClass( 'is-active' );
                            $status.text( '' );
                            $start.prop( 'disabled', false );
                        } else {
                            failImport( response );
                        }
                    },
                    error: function() {
                        failImport();
                    }
                } );
            }

            function renderPreview( preview, total ) {
                if ( ! preview || ! preview.columns ) {
                    return;
                }
                var $tr = $( '<tr></tr>' );
                $.each( preview.columns, function( i, col ) {
                    $tr.append( $( '<th></th>' ).text( col ) );
                } );
                $previewHead.empty().append( $tr );

                $previewBody.empty();
                $.each( preview.rows, function( i, row ) {
                    var $row = $( '<tr></tr>' );
                    $.each( row, function( j, cell ) {
                        $row.append( $( '<td></td>' ).text( cell ) );
                    } );
                    $previewBody.append( $row );
                } );

                var shown = preview.rows ? preview.rows.length : 0;
                $previewCount.text( total + ' row' + ( 1 === total ? '' : 's' ) + ' — showing first ' + shown );
                $preview.addClass( 'is-active' );
            }

            // Click / keyboard to open the native picker.
            $dropzone.on( 'click', function() {
                $file.trigger( 'click' );
            } );
            $dropzone.on( 'keydown', function( e ) {
                if ( 'Enter' === e.key || ' ' === e.key ) {
                    e.preventDefault();
                    $file.trigger( 'click' );
                }
            } );

            $file.on( 'change', function() {
                if ( this.files && this.files.length ) {
                    pickFile( this.files[0] );
                }
            } );

            // Drag & drop.
            $dropzone.on( 'dragover dragenter', function( e ) {
                e.preventDefault();
                e.stopPropagation();
                $dropzone.addClass( 'dragover' );
            } );
            $dropzone.on( 'dragleave dragend drop', function( e ) {
                e.preventDefault();
                e.stopPropagation();
                $dropzone.removeClass( 'dragover' );
            } );
            $dropzone.on( 'drop', function( e ) {
                var dt = e.originalEvent.dataTransfer;
                if ( dt && dt.files && dt.files.length ) {
                    pickFile( dt.files[0] );
                }
            } );

            $start.on( 'click', function() {
                if ( ! job.id ) {
                    return;
                }
                if ( ! confirm( t( 'importConfirm', 'Import all rows from this CSV now?' ) ) ) { // eslint-disable-line no-alert
                    return;
                }
                startImport();
            } );

            function currentOptions() {
                return {
                    status_mode: $( '#searchfit_import_status' ).val() || 'csv',
                    duplicate_mode: $( '#searchfit_import_duplicates' ).val() || 'update',
                    author_id: $( '#searchfit_import_author' ).val() || 0,
                    category_id: $( '#searchfit_import_category' ).val() || 0,
                    tag_ids: ( $( '#searchfit_import_tags' ).val() || [] ).join( ',' )
                };
            }

            var totals = { created: 0, updated: 0, skipped: 0, error: 0 };

            function startImport() {
                resetProgress();
                totals = { created: 0, updated: 0, skipped: 0, error: 0 };
                $start.prop( 'disabled', true );
                $progress.addClass( 'is-active' );
                runBatch( job.id, job.total, 0, currentOptions() );
            }

            function runBatch( jobId, total, offset, options ) {
                $status.text( t( 'importWorking', 'Importing…' ) + ' ' + offset + ' / ' + total );

                $.ajax( {
                    url: searchfitAdmin.ajaxUrl,
                    type: 'POST',
                    data: $.extend( {
                        action: 'searchfit_import_batch',
                        nonce: searchfitAdmin.importNonce,
                        job_id: jobId,
                        offset: offset,
                        batch_size: batchSize
                    }, options ),
                    success: function( response ) {
                        if ( ! response || ! response.success || ! response.data ) {
                            failImport( response );
                            return;
                        }
                        var data = response.data;
                        tally( data.results );

                        var pct = data.total ? Math.round( ( data.processed / data.total ) * 100 ) : 100;
                        $bar.css( 'width', pct + '%' );
                        $status.text( t( 'importWorking', 'Importing…' ) + ' ' + data.processed + ' / ' + data.total );

                        if ( data.done ) {
                            finishImport( data.total );
                        } else {
                            runBatch( jobId, data.total, data.processed, options );
                        }
                    },
                    error: function() {
                        failImport();
                    }
                } );
            }

            function tally( results ) {
                if ( ! results || ! results.length ) {
                    return;
                }
                $.each( results, function( idx, r ) {
                    if ( 'created' === r.status ) {
                        totals.created++;
                    } else if ( 'updated' === r.status ) {
                        totals.updated++;
                    } else if ( 'skipped' === r.status ) {
                        totals.skipped++;
                    } else if ( 'error' === r.status ) {
                        totals.error++;
                    }
                } );
            }

            function chip( count, cls, label ) {
                return $( '<span></span>' )
                    .addClass( 'searchfit-summary-chip' )
                    .addClass( cls )
                    .text( count + ' ' + label );
            }

            function finishImport( total ) {
                $bar.css( 'width', '100%' );
                $status.text( t( 'importDone', 'Import complete.' ) + ' (' + total + ')' );

                $summary.addClass( 'is-active' ).empty()
                    .append( chip( totals.created, 'created', t( 'importCreated', 'created' ) ) )
                    .append( chip( totals.updated, 'updated', t( 'importUpdated', 'updated' ) ) )
                    .append( chip( totals.skipped, '', t( 'importSkipped', 'skipped' ) ) );

                if ( totals.error ) {
                    $summary.append( chip( totals.error, 'failed', t( 'importFailed', 'failed' ) ) );
                }

                // The job file is consumed on completion — a re-run would need a
                // fresh upload, so keep the button disabled until a new file is
                // dropped.
                job = { id: '', total: 0 };
                $start.prop( 'disabled', true );
            }

            function failImport( response ) {
                var message = '';
                if ( response && response.data && response.data.message ) {
                    message = response.data.message;
                }
                showError( message );
                $progress.removeClass( 'is-active' );
                // Allow a retry only while we still have a parsed job.
                $start.prop( 'disabled', ! job.id );
            }
        } )();
    } );
} )( jQuery );
