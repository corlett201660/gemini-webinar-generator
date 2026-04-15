jQuery(document).ready(function($) {
    'use strict';
    
    // --- Dynamic Presenter Fields Logic ---
    const presenterCountSelect = $('#presenter_count');
    const presenterDetailsWrapper = $('#presenter-details-wrapper');
    const presenterFields = $('.presenter-fields');
    function togglePresenterFields() {
        const count = parseInt(presenterCountSelect.val(), 10);
        if (count > 1) {
            presenterDetailsWrapper.show();
            presenterFields.each(function() {
                const presenterId = $(this).data('presenter-id');
                if (presenterId <= count) {
                    $(this).show();
                } else {
                    $(this).hide();
                }
            });
        } else {
            presenterDetailsWrapper.hide();
        }
    }
    togglePresenterFields();
    presenterCountSelect.on('change', togglePresenterFields);

    // --- Save & Generate Logic ---
    const generateBtn = $('#gwg-generate-btn');
    const spinner = $('#gwg-spinner');
    const statusDiv = $('#gwg-status');
    const postForm = $('#post');
    if (generateBtn.length) {
        generateBtn.on('click', function(e) {
            e.preventDefault();
            spinner.addClass('is-active');
            statusDiv.text('Saving & Generating...');
            statusDiv.css('color', '');
            generateBtn.prop('disabled', true);
            $('input[name="gwg_generate_after_save"]').remove();
            $('input[name="gwg_revision_notes"]').remove();
            const generateFlagInput = $('<input>').attr('type', 'hidden').attr('name', 'gwg_generate_after_save').val('1');
            postForm.append(generateFlagInput);
            const revisionNotes = $('#gwg_revision_notes').val();
            if (revisionNotes) {
                const notesInput = $('<input>').attr('type', 'hidden').attr('name', 'gwg_revision_notes').val(revisionNotes);
                postForm.append(notesInput);
            }
            let saveButton = $('#save-post');
            if (!saveButton.is(':visible')) { saveButton = $('#publish'); }
            if (saveButton.length) { saveButton.trigger('click'); } 
            else { postForm.trigger('submit'); }
        });
    }

    // --- Generate Assets Logic ---
    const generateAssetsBtn = $('#gwg-generate-assets-btn'); // Corrected selector
    if (generateAssetsBtn.length) {
        generateAssetsBtn.on('click', function(e) {
            e.preventDefault();
            const postId = $('#post_ID').val();
            const nonce = $('#gwg_ajax_nonce_field').val();
            spinner.addClass('is-active');
            statusDiv.text('Generating all assets... This may take a moment.');
            statusDiv.css('color', '#0073aa');
            generateAssetsBtn.prop('disabled', true);
            if(generateBtn.length) {
                 generateBtn.prop('disabled', true);
            }
            $.ajax({
                url: ajaxurl,
                type: 'POST',
                data: {
                    action: 'gwg_generate_assets',
                    nonce: nonce,
                    post_id: postId
                },
                success: function(response) {
                    spinner.removeClass('is-active');
                    if (response.success) {
                        statusDiv.text(response.data.message + ' The page will now reload.');
                        statusDiv.css('color', '#46b450');
                        setTimeout(function() {
                            location.reload();
                        }, 1500);
                    } else {
                        statusDiv.text('Error: ' + response.data);
                        statusDiv.css('color', '#dc3232');
                        generateAssetsBtn.prop('disabled', false);
                        if(generateBtn.length) {
                            generateBtn.prop('disabled', false);
                        }
                    }
                },
                error: function(xhr) {
                    spinner.removeClass('is-active');
                    statusDiv.text('An unknown AJAX error occurred.');
                    statusDiv.css('color', '#dc3232');
                    generateAssetsBtn.prop('disabled', false);
                    if(generateBtn.length) {
                         generateBtn.prop('disabled', false);
                    }
                }
            });
        });
    }

    // --- Selection Helper & Modal Logic ---
    const revisionNotesTextarea = $('#gwg_revision_notes');
    let currentSelectionText = '';
    const helperBar = $('#selectionHelper');
    function initializeEditorObserver() {
        const editorIframe = document.getElementById('content_ifr');
        if (editorIframe && editorIframe.contentDocument) {
             bindSelectionEvents(editorIframe.contentDocument);
        } else {
            setTimeout(initializeEditorObserver, 100);
        }
    }
    if (revisionNotesTextarea.length > 0) {
        initializeEditorObserver();
    }
    function bindSelectionEvents(doc) {
        $(doc).on('mouseup', function() {
            const selectedText = doc.getSelection().toString().trim();
            if (selectedText.length > 2) {
                currentSelectionText = selectedText;
                helperBar.show();
            } else {
                if (!helperBar.is(':hover')) {
                    hideSelectionHelper();
                }
            }
        });
    }
    function hideSelectionHelper() {
        helperBar.hide();
        currentSelectionText = '';
    }
    helperBar.on('click', '.feedback-icon-btn', function() {
        const feedbackType = $(this).data('feedback-type');
        if (!currentSelectionText) return;
        if (feedbackType === 'NOTE') {
            openNoteModal();
        } else {
            addFeedbackToNotes(feedbackType);
        }
    });
    function addFeedbackToNotes(type) {
        const newNote = `${type}: "${currentSelectionText}"\n\n`;
        revisionNotesTextarea.val(newNote + revisionNotesTextarea.val());
        hideSelectionHelper();
        const editorIframe = document.getElementById('content_ifr');
        if (editorIframe) editorIframe.contentDocument.getSelection().removeAllRanges();
    }
    const modal = $('#gwg-add-note-modal');
    const quoteEl = $('#gwg-note-modal-quote');
    const noteInput = $('#gwg-note-modal-input');
    function openNoteModal() {
        quoteEl.text(`"${currentSelectionText}"`);
        noteInput.val('');
        modal.css('display', 'flex');
        hideSelectionHelper();
    }
    $('#gwg-save-note-btn').on('click', function() {
        const note = noteInput.val().trim();
        if (note) {
            const newNote = `Regarding: "${currentSelectionText}"\n- Note: ${note}\n\n`;
            revisionNotesTextarea.val(newNote + revisionNotesTextarea.val());
        }
        modal.hide();
    });
    $('.gwg-modal-close').on('click', function() {
        modal.hide();
    });
});
