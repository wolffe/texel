/**
 * Texel - Simple Post Editor JavaScript
 * WordPress CodeMirror integration and loading functionality
 */

document.addEventListener('DOMContentLoaded', function () {
    var contentTextarea = document.getElementById('texel_content');

    if (contentTextarea && typeof wp !== 'undefined' && wp.codeEditor) {
        // Simple WordPress CodeMirror initialization with default settings
        try {
            var editor = wp.codeEditor.initialize(contentTextarea);

            // Handle form submission to ensure textarea is updated
            var form = contentTextarea.closest('form');
            if (form) {
                form.addEventListener('submit', function () {
                    if (editor && typeof editor.codemirror !== 'undefined') {
                        contentTextarea.value = editor.codemirror.getValue();
                    }
                });
            }

            // Add some keyboard shortcuts
            if (editor && editor.codemirror) {
                // Tab for indentation
                editor.codemirror.setOption('extraKeys', {
                    'Tab': function (cm) {
                        cm.replaceSelection('    ', 'end');
                    },
                    'Shift-Tab': function (cm) {
                        var cursor = cm.getCursor();
                        var line = cm.getLine(cursor.line);
                        if (line.startsWith('    ')) {
                            cm.replaceRange('', { line: cursor.line, ch: 0 }, { line: cursor.line, ch: 4 });
                        }
                    }
                });
            }
        } catch (error) {
            // Fallback: textarea remains visible with basic functionality
        }

    } else if (contentTextarea) {
        // Add basic tab functionality as fallback
        contentTextarea.addEventListener('keydown', function (e) {
            if (e.key === 'Tab') {
                e.preventDefault();
                var start = this.selectionStart;
                var end = this.selectionEnd;
                this.value = this.value.substring(0, start) + '    ' + this.value.substring(end);
                this.selectionStart = this.selectionEnd = start + 4;
            }
        });
    }
});

/**
 * Loading functionality for dropdowns on main plugin page
 */
function texelShowLoading(element) {
    var overlay = document.getElementById("texel-loading-overlay");
    if (overlay) {
        overlay.style.display = "flex";
    }

    // Submit the form after showing loading
    setTimeout(function () {
        element.form.submit();
    }, 100);
}

// Hide loading on page load (in case of refresh)
document.addEventListener("DOMContentLoaded", function () {
    var overlay = document.getElementById("texel-loading-overlay");
    if (overlay) {
        overlay.style.display = "none";
    }

    // Add loading to term selector if it exists
    var termSelector = document.querySelector("select[name=\"term_id\"]");
    if (termSelector) {
        termSelector.setAttribute("id", "texel-term-selector");
        termSelector.setAttribute("onchange", "texelShowLoading(this)");
    }

    // Featured image functionality
    initFeaturedImageUpload();

    // Attachments management functionality
    initAttachmentsManagement();
});

/**
 * Initialize featured image upload functionality
 */
function initFeaturedImageUpload() {
    var uploadButton = document.getElementById('texel-upload-btn');
    var removeButton = document.querySelector('.texel-remove-featured-image');
    var hiddenInput = document.getElementById('texel_featured_image');

    if (uploadButton) {
        uploadButton.addEventListener('click', function (e) {
            e.preventDefault();

            // Try to use WordPress media uploader if available
            if (typeof wp !== 'undefined' && wp.media) {
                var mediaUploader = wp.media({
                    title: 'Select Featured Image',
                    button: {
                        text: 'Use this image'
                    },
                    multiple: false
                });

                mediaUploader.on('select', function () {
                    var attachment = mediaUploader.state().get('selection').first().toJSON();

                    // Update hidden input
                    if (hiddenInput) {
                        hiddenInput.value = attachment.id;
                    }

                    // Update preview
                    updateFeaturedImagePreview(attachment.id, attachment.url, attachment.alt);

                    // Update button text
                    if (uploadButton) {
                        uploadButton.textContent = 'Change Image';
                    }
                });

                mediaUploader.open();
            } else {
                // Fallback: Show message that media uploader is not available
                alert('WordPress Media Library is not available. Please ensure you are logged in and on an admin page.');
            }
        });
    }

    if (removeButton) {
        removeButton.addEventListener('click', function (e) {
            e.preventDefault();

            var postId = this.getAttribute('data-post-id');

            if (confirm('Are you sure you want to remove the featured image?')) {
                // Clear hidden input
                if (hiddenInput) {
                    hiddenInput.value = '';
                }

                // Remove preview
                var currentImageContainer = document.querySelector('.texel-current-featured-image');
                if (currentImageContainer) {
                    currentImageContainer.remove();
                }

                // Update button text
                if (uploadButton) {
                    uploadButton.textContent = 'Set Featured Image';
                }
            }
        });
    }
}

/**
 * Update featured image preview
 */
function updateFeaturedImagePreview(imageId, imageUrl, altText) {
    // Remove existing preview
    var existingPreview = document.querySelector('.texel-current-featured-image');
    if (existingPreview) {
        existingPreview.remove();
    }

    // Create thumbnail URL
    var thumbnailUrl = imageUrl.replace(/(\.[^.]+)$/, '-150x150$1');

    // Create new preview
    var previewContainer = document.createElement('div');
    previewContainer.className = 'texel-current-featured-image';

    var img = document.createElement('img');
    img.src = thumbnailUrl;
    img.alt = altText || '';
    img.className = 'texel-featured-image-preview';

    var removeButton = document.createElement('button');
    removeButton.type = 'button';
    removeButton.className = 'button texel-remove-featured-image';
    removeButton.setAttribute('data-post-id', document.getElementById('texel-upload-btn') ? document.getElementById('texel-upload-btn').closest('form').querySelector('input[name="post_id"]').value : '');
    removeButton.textContent = 'Remove';

    previewContainer.appendChild(img);
    previewContainer.appendChild(removeButton);

    // Insert before upload section
    var uploadContainer = document.querySelector('.texel-featured-image-upload');
    if (uploadContainer) {
        uploadContainer.parentNode.insertBefore(previewContainer, uploadContainer);
    }

    // Re-bind remove button event
    removeButton.addEventListener('click', function (e) {
        e.preventDefault();

        if (confirm('Are you sure you want to remove the featured image?')) {
            var hiddenInput = document.getElementById('texel_featured_image');
            if (hiddenInput) {
                hiddenInput.value = '';
            }

            previewContainer.remove();

            var uploadButton = document.getElementById('texel-upload-btn');
            if (uploadButton) {
                uploadButton.textContent = 'Set Featured Image';
            }
        }
    });
}

/**
 * Initialize attachments management
 */
function initAttachmentsManagement() {
    var manageButton = document.querySelector('.texel-manage-attachments-button');
    var galleryContainer = document.querySelector('.texel-attachments-gallery');
    var postId = document.getElementById('texel-upload-btn') ? document.getElementById('texel-upload-btn').closest('form').querySelector('input[name="post_id"]').value : '';

    if (!manageButton || !galleryContainer || !postId) {
        return;
    }

    manageButton.addEventListener('click', function (e) {
        e.preventDefault();

        var attachmentsUploader = wp.media({
            title: 'Manage Media (upload, delete, reorder)',
            button: {
                text: 'Close'
            },
            states: [
                new wp.media.controller.Library({
                    title: 'Manage media (upload, delete, reorder)',
                    filterable: 'all',
                    sortable: true,
                    multiple: true,
                    library: wp.media.query({
                        type: 'image',
                        uploadedTo: postId
                    })
                })
            ]
        });

        attachmentsUploader.on('select', function () {
            var selection = attachmentsUploader.state().get('selection');
            var attachmentIds = [];

            selection.each(function (attachment) {
                attachmentIds.push(attachment.id);
            });

            // Refresh the gallery after selection
            if (attachmentIds.length > 0) {
                location.reload(); // Simple refresh to show updated attachments
            }
        });

        attachmentsUploader.on('open', function () {
            var selection = attachmentsUploader.state().get('selection');

            // Pre-select existing attachments
            var existingAttachments = document.querySelectorAll('.texel-attachment-item');
            existingAttachments.forEach(function (item) {
                var attachmentId = item.getAttribute('data-attachment-id');
                if (attachmentId) {
                    var attachment = wp.media.attachment(attachmentId);
                    attachment.fetch();
                    selection.add(attachment);
                }
            });
        });

        attachmentsUploader.open();
    });

    // Handle attachment removal
    galleryContainer.addEventListener('click', function (e) {
        if (e.target.classList.contains('texel-remove-attachment')) {
            e.preventDefault();

            var attachmentId = e.target.getAttribute('data-attachment-id');
            var attachmentItem = e.target.closest('.texel-attachment-item');

            if (confirm('Are you sure you want to remove this attachment?')) {
                // Remove the attachment from the post
                fetch(texel_ajax ? texel_ajax.ajaxurl : '/wp-admin/admin-ajax.php', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/x-www-form-urlencoded',
                    },
                    body: 'action=texel_remove_attachment&attachment_id=' + attachmentId + '&post_id=' + postId + '&nonce=' + (texel_ajax ? texel_ajax.nonce : '')
                })
                    .then(function (response) {
                        return response.json();
                    })
                    .then(function (data) {
                        if (data.success) {
                            attachmentItem.remove();
                        } else {
                            alert('Error removing attachment: ' + (data.data || 'Unknown error'));
                        }
                    })
                    .catch(function (error) {
                        alert('Error removing attachment');
                    });
            }
        }
    });
}
