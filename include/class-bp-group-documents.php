<?php

//bp-group-documents/includeclass-bp-group-documents.php
/**
 * last edit 2.1.1 (security hardening)
 */
// Exit if accessed directly
if (!defined('ABSPATH')) {
    exit;
}

/**
 * @version 2.1.1
 */
class BP_Group_Documents {

    public $id; // int
    public $user_id; // int
    public $group_id; // int
    public $created_ts; // unix timestamp
    public $modified_ts; // unix timestamp
    public $file; // varchar
    public $name; // varchar
    public $description; // text
    public $featured; // bool
    public $download_count; // int

    /**
     * @var   string
     * @since version 1.25
     */
    public $file_extension;

    /**
     *
     * @var array
     * @since  version 2.0
     */
    protected $casts = [
        'id' => 'int',
        'user_id' => 'int',
        'group_id' => 'int',
        'download_count' => 'int',
        'featured' => 'bool',
    ];

    /**
     * Constructor
     *
     * The constructor will either create a new empty object if no ID is set,
     * or fill the object with a row from the table, or the passed parameters,
     * if an ID is provided.
     *
     * @param int|string|null $id     ID of the document.
     * @param array|bool      $params Parameters to populate the object (optional).
     */
    public function __construct($id = null, $params = false) {
        if (null !== $id && ctype_digit((string) $id) && (int) $id > 0) {
            $this->id = (int) $id;
            if ($params) {
                $this->populate_passed($params);
            } else {
                $this->populate();
            }
            /**
             * @since version 2.0
             */
            foreach ($this->casts as $key => $value) {
                switch ($value) {
                    case 'int':
                        $this->$key = (int) $this->$key; // Convert to int
                        break;
                    case 'bool':
                        $this->$key = (bool) $this->$key;  // Convert to boolean
                        break;
                    default:
                        break;
                }
            }
        }
    }

    /**
     * Populate object with data from the database.
     *
     * This method will populate the object with a row from the database,
     * based on the ID passed to the constructor.
     *
     * @version 2.0, add cast of types
     */
    private function populate() {
        global $wpdb;
        $row = $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . BP_GROUP_DOCUMENTS_TABLE . ' WHERE id = %d', $this->id));
        if (isset($row)) {
            foreach ($this as $field => $value) {
                if (isset($row->$field)) {
                    $this->$field = $row->$field;
                }
            }
        }
    }

    /**
     * Populate object with passed parameters.
     *
     * This method will populate the object with the passed parameters,
     * saving a call to the database.
     *
     * @param array $params Parameters to populate the object.
     */
    private function populate_passed($params) {
        // If checkbox is unchecked, nothing will be present
        // Turn absence of "true" into a "false"
        if (!isset($params['featured'])) {
            $params['featured'] = false;
        }

        foreach ($this as $key => $value) {
            if (isset($params[$key])) {
                $this->$key = $params[$key];
            }
        }
    }

    /**
     * Populate object by file name.
     *
     * This will populate the object's properties based on the passed file name.
     * It will return false if the name is not found.
     *
     * @param  string $file File name to search for.
     * @return bool True if file is found and populated, otherwise false.
     */
    public function populate_by_file($file) {
        global $wpdb;

        // Escape the file to prevent SQL injection
        $file = sanitize_text_field(wp_unslash($file));
        $like = '%' . $wpdb->esc_like($file) . '%';
        $row = $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . BP_GROUP_DOCUMENTS_TABLE . ' WHERE file LIKE %s', $like));
        if ($row) {
            foreach ($this as $field => $value) {
                if (isset($row->$field)) {
                    $this->$field = $row->$field;
                }
            }

            return true;
        }
        return false;
    }

    /**
     * Clear cache after update.
     * Clears the cache for all transients related to group documents
     * in both single-site and multisite installations.
     *
     * This includes the following prefixes:
     * - 'bp_group_docs_usergroups_'
     * - 'bp_group_documents_list_'
     * - 'bp_group_documents_newest_widget_'
     * - 'bp_group_documents_popular_widget_'
     * This method should be called whenever the document is updated or deleted
     * to invalidate the cached version of the document.
     *
     * @since 2.0
     */
    public function clear_cache() {
        global $wpdb;
        // Check if the 'bp-group-documents-category' cookie is set
        if (isset($_COOKIE['bp-group-documents-category'])) {
            // Remove the cookie by setting its expiration time to one hour ago
            // COOKIEPATH and COOKIE_DOMAIN ensure the cookie is correctly removed based on WordPress settings
            setcookie('bp-group-documents-category', '', time() - 3600, COOKIEPATH, COOKIE_DOMAIN);
            unset($_COOKIE['bp-group-documents-category']);
        }

        // Check if the 'bp-group-documents-order' cookie is set
        if (isset($_COOKIE['bp-group-documents-order'])) {
            // Remove the cookie by setting its expiration time to one hour ago
            // COOKIEPATH and COOKIE_DOMAIN ensure the cookie is correctly removed based on WordPress settings

            setcookie('bp-group-documents-order', '', time() - 3600, COOKIEPATH, COOKIE_DOMAIN);
            unset($_COOKIE['bp-group-documents-order']);
        }

        // Clear cache for the document by ID and file name
        if ($this->id) {
            wp_cache_delete('bp_group_document_' . $this->id, 'bp-group-documents');
        }

        if ($this->file) {
            wp_cache_delete('bp_group_document_file_' . md5($this->file), 'bp-group-documents');
        }

        // List of prefixes for transients related to group documents
        $prefixes = [
            '_transient_bp_group_docs_usergroups_',
            '_transient_bp_group_documents_list_',
            '_transient_bp_group_documents_newest_widget_',
            '_transient_bp_group_documents_popular_widget_',
        ];

        // Loop through each prefix to delete transients in single-site installations
        foreach ($prefixes as $prefix) {
            $wpdb->query(
                    $wpdb->prepare(
                            "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s",
                            $wpdb->esc_like($prefix) . '%'
                    )
            );
        }

        // If multisite, also delete transients from the sitemeta table
        if (is_multisite()) {
            $site_prefixes = array_map(
                    function ($prefix) {
                        return str_replace('_transient_', '_site_transient_', $prefix);
                    },
                    $prefixes
            );

            foreach ($site_prefixes as $site_prefix) {
                $wpdb->query(
                        $wpdb->prepare(
                                "DELETE FROM {$wpdb->sitemeta} WHERE meta_key LIKE %s",
                                $wpdb->esc_like($site_prefix) . '%'
                        )
                );
            }
        }
    }

    /**
     * save()
     *
     * This method will save an object to the database. It will dynamically switch between
     * INSERT and UPDATE depending on whether or not the object already exists in the database.
     *
     * @global wpdb $wpdb WordPress database abstraction object.
     * @param  bool $check_file_upload Whether to validate and process the uploaded file.
     * @return bool|int Query result or false on failure.
     *
     * @version 2.1.1, 22/12/2026
     */
    public function save($check_file_upload = true) {
        global $wpdb;

        // Trigger action before saving
        do_action('bp_group_documents_data_before_save', $this);

        //    echo '<pre>';
        ////var_dump($this);
        //    echo '</pre>';
        if ($this->id) {
            /**
             * @since 2.1.1
             */
            if (!$this->current_user_can('edit')) {
                do_action('bp_group_documents_data_failed_save', $this);
                return false;
            }
            // Clear cache before saving
            $this->clear_cache();

            // Update existing record
            $result = $wpdb->query(
                    $wpdb->prepare(
                            'UPDATE ' . BP_GROUP_DOCUMENTS_TABLE . ' SET
						modified_ts = %d,
						name = %s,
						description = %s,
						featured = %d
					WHERE id = %d AND group_id = %d',
                            time(),
                            $this->name,
                            $this->description,
                            (int) $this->featured,
                            (int) $this->id,
                            (int) $this->group_id
                    )
            );
        } else {
            if (!$this->current_user_can('add', $this->group_id)) {
                do_action('bp_group_documents_data_failed_save', $this);
                return false;
            }

            // Clear cache before saving
            $this->clear_cache();

            // Insert new record
            if ($check_file_upload) {
                if (!$this->upload_file()) {
                    return false;
                }
            }

            $result = $wpdb->query(
                    $wpdb->prepare(
                            'INSERT INTO ' . BP_GROUP_DOCUMENTS_TABLE . ' (
						user_id,
						group_id,
						created_ts,
						modified_ts,
						file,
						name,
						description,
						featured
					) VALUES (
						%d, %d, %d, %d, %s, %s, %s, %d
					)',
                            (int) $this->user_id,
                            (int) $this->group_id,
                            time(),
                            time(),
                            $this->file,
                            $this->name,
                            $this->description,
                            (int) $this->featured
                    )
            );
        }

        if (false === $result) {
            // Trigger action when save fails
            do_action('bp_group_documents_data_failed_save', $this);
            return false;
        }

        // Set ID if it's a new document
        if (!$this->id) {
            $this->id = (int) $wpdb->insert_id;
        }

        // Trigger action after successful save
        do_action('bp_group_documents_data_after_save', $this);

        return $result;
    }

    /**
     * increment_download_count()
     *
     * Adds one to the download count for the current document
     *
     * @return bool|int Query result on success or false on failure.
     */
    public function increment_download_count() {
        global $wpdb;

        // Increment download count in the database
        $result = $wpdb->query(
                $wpdb->prepare(
                        'UPDATE ' . BP_GROUP_DOCUMENTS_TABLE . ' SET download_count = (download_count + 1) WHERE id = %d',
                        (int) $this->id
                )
        );

        if ($result) {
            // Clear cache after incrementing the download count
            $this->clear_cache();
        }

        return $result;
    }

    /**
     * delete()
     *
     * This method will delete the corresponding row for an object from the database.
     *
     * @return bool|int Query result on success or false on failure.
     */
    public function delete() {
        global $wpdb;

        if ($this->current_user_can('delete')) {
            $file_path = $this->file ? $this->get_path(1) : '';

            $result = $wpdb->query(
                    $wpdb->prepare(
                            'DELETE FROM ' . BP_GROUP_DOCUMENTS_TABLE . ' WHERE id = %d AND group_id = %d',
                            (int) $this->id,
                            (int) $this->group_id
                    )
            );

            if ($result) {
                if ($file_path && file_exists($file_path)) {
                    //@unlink($this->get_path(1));
                    wp_delete_file($file_path);
                }
                // Clear cache after deletion
                $this->clear_cache();
            }

            return $result;
        }

        return false;
    }

    /**
     * Handles file uploads and validates the uploaded file before moving it.
     *
     * Validates the upload status, temporary file, file size, extension and
     * actual file type before storing the document.
     *
     * @since 2.1.1
     *
     * @return bool True on successful upload, false otherwise.
     */
    private function upload_file() {

        // Check that a file was selected.
        if (
                !isset($_FILES['bp_group_documents_file']) ||
                !is_array($_FILES['bp_group_documents_file']) ||
                empty($_FILES['bp_group_documents_file']['name'])
        ) {
            bp_core_add_message(
                    esc_html__('Whoops! There was no file selected for upload.', 'bp-group-documents'),
                    'error'
            );
            return false;
        }

        $file = $_FILES['bp_group_documents_file'];

        // Validate the upload error.
        if (!isset($file['error']) || !is_scalar($file['error'])) {
            bp_core_add_message(
                    esc_html__('There was a problem uploading your file.', 'bp-group-documents'),
                    'error'
            );
            return false;
        }

        $error = (int) $file['error'];

        if (UPLOAD_ERR_OK !== $error) {
            switch ($error) {
                case UPLOAD_ERR_INI_SIZE:
                case UPLOAD_ERR_FORM_SIZE:
                    bp_core_add_message(
                            esc_html__('There was a problem; your file is larger than is allowed by the site administrator.', 'bp-group-documents'),
                            'error'
                    );
                    break;
                case UPLOAD_ERR_PARTIAL:
                    bp_core_add_message(
                            esc_html__('There was a problem; the file was only partially uploaded.', 'bp-group-documents'),
                            'error'
                    );
                    break;
                case UPLOAD_ERR_NO_FILE:
                    bp_core_add_message(
                            esc_html__('There was a problem; no file was found for the upload.', 'bp-group-documents'),
                            'error'
                    );
                    break;
                case UPLOAD_ERR_NO_TMP_DIR:
                    bp_core_add_message(
                            esc_html__('There was a problem; the temporary folder for the file is missing.', 'bp-group-documents'),
                            'error'
                    );
                    break;
                case UPLOAD_ERR_CANT_WRITE:
                    bp_core_add_message(
                            esc_html__('There was a problem; the file could not be saved.', 'bp-group-documents'),
                            'error'
                    );
                    break;
                case UPLOAD_ERR_EXTENSION:
                    bp_core_add_message(
                            esc_html__('A PHP extension stopped the file upload.', 'bp-group-documents'),
                            'error'
                    );
                    break;
                default:
                    bp_core_add_message(
                            esc_html__('There was a problem uploading your file.', 'bp-group-documents'),
                            'error'
                    );
                    break;
            }
            return false;
        }

        // Validate the temporary uploaded file.
        if (
                empty($file['tmp_name']) ||
                !is_string($file['tmp_name']) ||
                !is_uploaded_file($file['tmp_name'])
        ) {
            bp_core_add_message(
                    esc_html__('The uploaded file is invalid.', 'bp-group-documents'),
                    'error'
            );
            return false;
        }

        // Validate the original filename and allowed extension.
        if (!isset($file['name']) || !is_string($file['name'])) {
            bp_core_add_message(
                    esc_html__('This file type is not allowed. Please try one of the permitted document formats.', 'bp-group-documents'),
                    'error'
            );
            return false;
        }

        $raw_name = sanitize_text_field(wp_unslash($file['name']));
        $sanitized_name = sanitize_file_name($raw_name);

        if ('' === $sanitized_name || !bp_group_documents_check_ext($sanitized_name)) {
            bp_core_add_message(
                    esc_html__('This file type is not allowed. Please try one of the permitted document formats.', 'bp-group-documents'),
                    'error'
            );
            return false;
        }

        // Validate the actual file type and guard against extension mismatches.
        $file_type = wp_check_filetype_and_ext(
                $file['tmp_name'],
                $sanitized_name
        );

        $claimed_ext = strtolower(pathinfo($sanitized_name, PATHINFO_EXTENSION));

        if (!empty($file_type['ext'])) {
            $detected_ext = strtolower($file_type['ext']);

            if (!bp_group_documents_check_ext('document.' . $detected_ext)) {
                bp_core_add_message(
                        esc_html__('This file type is not allowed. Please try one of the permitted document formats.', 'bp-group-documents'),
                        'error'
                );
                return false;
            }

            // Normalize common JPEG/TIFF aliases before comparing.
            $aliases = array(
                'jpe' => 'jpg',
                'jpeg' => 'jpg',
                'tif' => 'tiff',
            );
            $norm_claimed = isset($aliases[$claimed_ext]) ? $aliases[$claimed_ext] : $claimed_ext;
            $norm_detected = isset($aliases[$detected_ext]) ? $aliases[$detected_ext] : $detected_ext;

            if ($norm_claimed !== $norm_detected) {
                bp_core_add_message(
                        esc_html__('The file contents do not match its extension. Make sure the file was not renamed incorrectly and try again.', 'bp-group-documents'),
                        'error'
                );
                return false;
            }
        } elseif (empty($file_type['type']) && !bp_group_documents_check_ext($sanitized_name)) {
            bp_core_add_message(
                    esc_html__('The file could not be verified. Please re-save it from its application and try again.', 'bp-group-documents'),
                    'error'
            );
            return false;
        }

        // Validate the uploaded file size from the temp file on disk.
        $file_size = filesize($file['tmp_name']);

        if (false === $file_size || $file_size <= 0) {
            bp_core_add_message(
                    esc_html__('The uploaded file size is invalid.', 'bp-group-documents'),
                    'error'
            );
            return false;
        }

        // Set the document display name if it was not provided.
        if (!$this->name) {
            $this->name = $sanitized_name;
        }

        // Allow existing filename filters to remain functional.
        $filename = apply_filters('bp_group_documents_filename_in', $sanitized_name);

        // Validate the filtered filename.
        if (
                !is_string($filename) ||
                '' === $filename ||
                $filename !== basename($filename) ||
                false !== strpos($filename, '..') ||
                !bp_group_documents_check_ext($filename)
        ) {
            bp_core_add_message(
                    esc_html__('The uploaded filename is invalid.', 'bp-group-documents'),
                    'error'
            );
            return false;
        }

        $this->file = $filename;

        // Get the destination path.
        $file_path = $this->get_path(0, 1);

        if (
                !is_string($file_path) ||
                '' === $file_path ||
                !is_dir(dirname($file_path)) ||
                !is_writable(dirname($file_path))
        ) {
            bp_core_add_message(
                    esc_html__('There was a problem saving your file, please try again.', 'bp-group-documents'),
                    'error'
            );
            return false;
        }

        // Move the uploaded file.
        if (!move_uploaded_file($file['tmp_name'], $file_path)) {
            bp_core_add_message(
                    esc_html__('There was a problem saving your file, please try again.', 'bp-group-documents'),
                    'error'
            );
            return false;
        }

        $this->clear_cache();

        return true;
    }

    /**
     * Determines whether the current user can perform an action on a document.
     *
     * For existing documents, permissions are always evaluated against the
     * document's owning group, regardless of the supplied group ID.
     *
     * @version 2.1.1
     *
     * @param string   $action   Action to check (add, edit, delete).
     * @param int|bool $group_id Optional group ID. Defaults to the document's
     *                           owning group for existing documents, or the
     *                           current group for new documents.
     * @return bool True if the user is permitted, false otherwise.
     */
    public function current_user_can($action, $group_id = false) {
        $bp = buddypress();
        $user_id = get_current_user_id();

        // Only allow recognized operations.
        if (!in_array($action, array('add', 'edit', 'delete'), true)) {
            return false;
        }

        // Existing documents must always be authorized
        // against their actual owning group.
        if ('add' !== $action) {

            $document_group_id = absint($this->group_id);

            // Fail closed if the document does not exist
            // or has no valid owning group.
            if (!$document_group_id) {
                return false;
            }

            // Reject a URL/request group that differs
            // from the document's actual group.
            if (
                    false !== $group_id &&
                    absint($group_id) !== $document_group_id
            ) {
                return false;
            }

            $group_id = $document_group_id;
        } elseif (!$group_id) {

            $group_id = isset($bp->groups->current_group->id) ? absint($bp->groups->current_group->id) : 0;
        }

        if (!$group_id) {
            return false;
        }

        // Super administrators retain their privileges.
        if (is_super_admin($user_id)) {
            return true;
        }

        // Check administrators against the actual target group.
        if (groups_is_user_admin($user_id, $group_id)) {
            return true;
        }

        switch ($action) {

            case 'add':
                switch (get_option('bp_group_documents_upload_permission')) {

                    case 'mods_decide':
                        switch (
                        groups_get_groupmeta(
                                $group_id,
                                'bp_group_documents_upload_permission'
                        )
                        ) {

                            case 'mods_only':
                                return groups_is_user_mod(
                                        $user_id,
                                        $group_id
                                );

                            case 'members':
                            default:
                                return groups_is_user_member(
                                        $user_id,
                                        $group_id
                                );
                        }

                    case 'mods_only':
                        return groups_is_user_mod(
                                $user_id,
                                $group_id
                        );

                    case 'members':
                    default:
                        return groups_is_user_member(
                                $user_id,
                                $group_id
                        );
                }

            case 'edit':
            case 'delete':
                $user_is_owner = (
                        absint($this->user_id) === $user_id
                );

                return (
                        groups_is_user_mod($user_id, $group_id) ||
                        (
                        groups_is_user_member($user_id, $group_id) &&
                        $user_is_owner
                        )
                );
        }

        return false;
    }

    /**
     * url()
     *
     * Returns the full URL of the document.
     * If $legacy_check is true (default), the function
     * will check past locations if the file is not found.
     *
     * @param int $legacy_check Whether to check legacy locations.
     */
    public function url($legacy_check = 1) {
        echo esc_url($this->get_url($legacy_check));
    }

    /**
     * get_url()
     *
     * Returns the full URL of the document.
     * If $legacy_check is true, it will check past locations if the file is not found.
     *
     * @param  int $legacy_check Whether to check legacy locations.
     * @return string Document URL.
     */
    public function get_url($legacy_check = 1) {
        // Preferred place for documents - in the upload folder, sorted by group
        if (function_exists('bp_core_avatar_upload_path')) {
            $document_url = str_replace(WP_CONTENT_DIR, content_url(), bp_core_avatar_upload_path()) . '/group-documents/' . $this->group_id . '/' . $this->file;
        } else {
            $path = get_blog_option(BP_ROOT_BLOG, 'upload_path'); // wp-content/blogs.dir/1/files
            $document_url = content_url() . str_replace('wp-content', '', $path);
            $document_url .= '/group-documents/' . $this->group_id . '/' . $this->file;
        }

        // Check if the URL is relative and append the base domain if needed
        if ('wp-content' === substr($document_url, 0, 10)) {
            $document_url = get_bloginfo('home') . '/' . $document_url;
        }

        // If legacy_check is true, attempt to check legacy locations if the file doesn't exist
        if ($legacy_check) {
            // This is the server path of the $document_url above
            $document_path = $this->get_path();
            if (!file_exists($document_path)) {
                // Check legacy override
                if (defined('BP_GROUP_DOCUMENTS_FILE_URL')) {
                    $document_url = BP_GROUP_DOCUMENTS_FILE_URL . $this->file;
                } else {
                    // If not there, check the legacy location
                    $document_url = plugins_url() . '/' . BP_GROUP_DOCUMENTS_DIR . '/documents/' . $this->file;
                }
            }
        }

        return apply_filters('bp_group_documents_file_url', $document_url, $this->group_id, $this->file);
    }

    /**
     * path()
     *
     * Returns the full server path of the document.
     *
     * If $legacy_check is true, the function will attempt to check
     * past locations if the existing document is not found (used for retrieval).
     *
     * If $create_folders is true, it will recursively create the path
     * to the new file (used for assignment).
     *
     * @param int $legacy_check   Whether to check legacy locations.
     * @param int $create_folders Whether to create missing directories.
     */
    public function path($legacy_check = 0, $create_folders = 0) {
        echo esc_url($this->get_path($legacy_check, $create_folders));
    }

    /**
     * get_path()
     *
     * Returns the full server path of the document.
     *
     * @param  int $legacy_check   Whether to check legacy locations.
     * @param  int $create_folders Whether to create missing directories.
     * @return string Document server path.
     */
    public function get_path($legacy_check = 0, $create_folders = 0) {
        // Place 'group-documents' on the same level as 'group-avatars'
        // Organize docs within group sub-folders
        if (function_exists('bp_core_avatar_upload_path')) { // BP 1.2 and later
            $document_dir = bp_core_avatar_upload_path() . '/group-documents/' . $this->group_id;
        } else { // BP 1.1
            $path = get_blog_option(BP_ROOT_BLOG, 'upload_path');
            $document_dir = WP_CONTENT_DIR . str_replace('wp-content', '', $path);
            $document_dir .= '/group-documents/' . $this->group_id;
        }

        // Create directory or .htaccess if necessary
        $this->create_dir_or_htaccess($document_dir);

        // Ideal location - use this if possible
        $document_path = $document_dir . '/' . $this->file;

        // If we're getting the existing file to display, it may not be there
        // If file is not found, check in legacy locations
        if ($legacy_check && !file_exists($document_path)) {
            // Check legacy override
            if (defined('BP_GROUP_DOCUMENTS_FILE_PATH')) {
                $document_path = BP_GROUP_DOCUMENTS_FILE_PATH . $this->file;
            } else {
                // If not there, check the legacy default
                $document_path = WP_PLUGIN_DIR . '/' . BP_GROUP_DOCUMENTS_DIR . '/documents/' . $this->file;
            }
        }

        return apply_filters('bp_group_documents_file_path', $document_path, $this->group_id, $this->file);
    }

    /**
     * Prints document categories.
     *
     * @since   version 0.5.4
     * @version 4.0 17/2/2025, compatibility with BP 12+
     * 3, 8/12/2014 fix category link
     * v2, 12/11/2014, category link added
     * v1, 21/5/2013, lenasterg
     */
    public function categories() {
        $toprint = '';
        $categories_of_document = $this->get_document_categories();
        $group = groups_get_group(array('group_id' => $this->group_id));

        if (!empty($categories_of_document)) {
            if (!is_wp_error($categories_of_document)) {
                echo esc_html__('In category:', 'bp-group-documents'); // Translators: Used before listing document categories

                $buddypress_version = bp_get_version(); // Get the BuddyPress version
                $compare_version = '12.0.0'; // The version to compare against
                // Compare the versions
                if (version_compare($buddypress_version, $compare_version, '>=')) {
                    foreach ($categories_of_document as $term) {
                        $toprint .= ' <strong><a href="' . esc_url(bp_get_group_url($group) . BP_GROUP_DOCUMENTS_SLUG . '?bpgrd-category=' . $term->term_id) . '">' . esc_html($term->name) . '</a></strong>,';
                    }
                } else {
                    foreach ($categories_of_document as $term) {
                        $toprint .= ' <strong><a href="' . esc_url(bp_get_group_permalink($group) . BP_GROUP_DOCUMENTS_SLUG . '?bpgrd-category=' . $term->term_id) . '">' . esc_html($term->name) . '</a></strong>,';
                    }
                }

                // Remove the last comma and append the period.
                echo wp_kses_post(rtrim($toprint, ',') . '. <br/>');
            }
        }
    }

    /**
     * Fetches document categories.
     *
     * @since   version 0.5.4
     * @version 1, 21/5/2013, lenasterg
     *
     * @return WP_Term[]|WP_Error Array of terms or WP_Error on failure.
     */
    public function get_document_categories() {
        $categories = wp_get_object_terms($this->id, 'group-documents-category');
        return $categories;
    }

    /**
     * icon()
     *
     * This method retrieves the appropriate icon URL based on the file type or extension,
     * escapes it for security, and outputs an HTML <img> tag with the icon.
     *
     * @return void This method outputs an HTML <img> tag and does not return any value.
     */
    public function icon() {
        // Get the icon URL based on the file type or extension
        $icon_url = $this->get_icon();

        // Check if the icon URL is valid (not false)
        if (false !== $icon_url) {
            // The alt attribute for the image provides context for the type of file it represents.
            echo '<img class="bp-group-documents-icon" src="' . esc_url($icon_url) . '" alt="' . sprintf(
                    // Translators: %s will be replaced with the file extension (e.g., .pdf, .jpg).
                    esc_attr__('Icon for file type: %s', 'bp-group-documents'),
                    esc_attr($this->file_extension)
            ) . '" />';
        }
    }

    /**
     * Get the icon URL based on the document's file extension.
     *
     * @return bool|string The URL to the icon image or false if no icon found.
     *
     * @todo: Make it search in a relative folder for icon images.
     *
     * @since version 1.25
     */
    public function get_icon() {
        $icons = array(
            'adp' => 'page_white_database.png',
            'as' => 'page_white_actionscript.png',
            'avi' => 'film.png',
            'bash' => 'script.png',
            'bz' => 'package.png',
            'bz2' => 'package.png',
            'c' => 'page_white_c.png',
            'cf' => 'page_white_coldfusion.png',
            'cpp' => 'page_white_cplusplus.png',
            'cs' => 'page_white_csharp.png',
            'css' => 'page_white_code.png',
            'deb' => 'package.png',
            'doc' => 'page_white_word.png',
            'docx' => 'page_white_word.png',
            'eps' => 'page_white_vector.png',
            'exe' => 'application_xp_terminal.png',
            'fh' => 'page_white_freehand.png',
            'fl' => 'page_white_flash.png',
            'gif' => 'picture.png',
            'gz' => 'package.png',
            'htm' => 'page_white_code.png',
            'html' => 'page_white_code.png',
            'iso' => 'cd.png',
            'java' => 'page_white_cup.png',
            'jpeg' => 'picture.png',
            'jpg' => 'picture.png',
            'json' => 'page_white_code.png',
            'm4a' => 'music.png',
            'mov' => 'film.png',
            'mdb' => 'page_white_database.png',
            'mp3' => 'music.png',
            'mp4' => 'mp4.png',
            'mpeg' => 'film.png',
            'msp' => 'page_white_paintbrush.png',
            'ods' => 'application_view_columns.png',
            'odt' => 'page_white_text.png',
            'ogg' => 'music.png',
            'perl' => 'script.png',
            'pdf' => 'page_white_acrobat.png',
            'php' => 'page_white_php.png',
            'png' => 'picture.png',
            'ppt' => 'page_white_powerpoint.png',
            'pps' => 'page_white_powerpoint.png',
            'pptx' => 'page_white_powerpoint.png',
            'ppsx' => 'ppsx.gif',
            'ps' => 'page_white_paintbrush.png',
            'rb' => 'page_white_ruby.png',
            'rtf' => 'page_white_text.png',
            'sh' => 'script.png',
            'sql' => 'database.png',
            'swf' => 'page_white_flash.png',
            'tar' => 'package.png',
            'txt' => 'page_white_text.png',
            'wav' => 'music.png',
            'xls' => 'page_white_excel.png',
            'xlsx' => 'page_white_excel.png',
            'xml' => 'page_white_code.png',
            'zip' => 'page_white_zip.png',
        );

        // Get file extension from document file
        $extension1 = substr($this->file, (strrpos($this->file, '.') + 1));
        $extension = strtolower($extension1);

        // If icon for the file extension does not exist, return false
        if (!isset($icons[$extension])) {
            return false;
        }

        // Cache the file extension so that it can be used elsewhere if needed
        $this->file_extension = $extension;

        // Build the icon folder URL
        $img_folder = plugins_url() . '/' . BP_GROUP_DOCUMENTS_DIR . '/images/icons/';

        $icon_url = $img_folder . $icons[$extension];

        // Allow other code to modify the icon URL if needed
        return apply_filters('bp_group_documents_get_icon', $icon_url);
    }

    /* Static Functions */

    /**
     * Get the document IDs for the current group.
     *
     * @global wpdb $wpdb WordPress database class.
     * @return array List of document IDs for the current group.
     *
     * @version 2, 12/11/2014
     */
    public static function get_ids_in_current_group() {
        global $wpdb;
        $bp = buddypress();

        // Get the current group ID from BuddyPress
        $group_id = isset($bp->groups->current_group->id) ? (int) $bp->groups->current_group->id : 0;
        if (!$group_id) {
            return array();
        }

        // Fetch the document IDs from the database for the given group
        return $wpdb->get_col($wpdb->prepare('SELECT id FROM ' . BP_GROUP_DOCUMENTS_TABLE . ' WHERE group_id = %d', $group_id));
    }

    /**
     * Get the total number of documents in a given group and category (if specified).
     *
     * @global wpdb     $wpdb     WordPress database class.
     * @param  int      $group_id The ID of the group.
     * @param  int|bool $category The category ID (optional).
     * @return int The total number of documents.
     *
     * @version 1.2.2.
     */
    public static function get_total($group_id, $category = false) {
        global $wpdb;

        // Base SQL query to count documents
        $sql = 'SELECT COUNT(*) FROM ' . BP_GROUP_DOCUMENTS_TABLE . ' WHERE group_id = %d ';

        if ($category) {
            // Get all object IDs for the given category
            $category_ids = get_objects_in_term($category, 'group-documents-category');

            if (!empty($category_ids) && !is_wp_error($category_ids)) {
                // Include the category IDs in the query
                $in_clause = '(' . implode(',', array_map('absint', $category_ids)) . ') ';
                $sql .= 'AND id IN ' . $in_clause;
            }
        }

        // Return the result
        return (int) $wpdb->get_var($wpdb->prepare($sql, (int) $group_id));
    }

    /**
     * Get the list of documents for a given group, with optional filters.
     *
     * @global wpdb       $wpdb     WordPress database abstraction object.
     * @param  int        $group_id The ID of the group.
     * @param  int|string $category The category filter (optional).
     * @param  string|int $sort     The sorting field (optional).
     * @param  string|int $order    The order direction (optional).
     * @param  int        $start    The starting point for pagination (optional).
     * @param  int        $items    The number of items to retrieve (optional).
     * @return array The list of documents for the given parameters.
     */
    public static function get_list_by_group($group_id, $category = 0, $sort = 0, $order = 0, $start = 0, $items = 0) {
        global $wpdb;

        $group_id = (int) $group_id;

        if (!$category && !$sort) {
            $result = $wpdb->get_results($wpdb->prepare('SELECT * FROM ' . BP_GROUP_DOCUMENTS_TABLE . ' WHERE group_id = %d ORDER BY name ASC', $group_id), ARRAY_A);
        } else {

            // Convert from 1-based to 0-based index for pagination
            $start = max(0, (int) $start - 1);
            $items = max(1, (int) $items);

            // Allowlist sort column and direction to prevent SQL injection
            $allowed_sort = array('created_ts', 'name', 'download_count');
            $sort_col = in_array($sort, $allowed_sort, true) ? $sort : 'created_ts';
            $order_dir = ('ASC' === strtoupper((string) $order)) ? 'ASC' : 'DESC';

            // Grab all object ids in the passed category
            $category_ids = get_objects_in_term($category, 'group-documents-category');
            $sql = 'SELECT * FROM ' . BP_GROUP_DOCUMENTS_TABLE . ' WHERE group_id = %d ';
            if (!empty($category_ids) && !is_wp_error($category_ids)) {
                $in_clause = '(' . implode(',', array_map('absint', $category_ids)) . ') ';
                $sql .= 'AND id IN ' . $in_clause;
            }
            $sql .= "ORDER BY {$sort_col} {$order_dir} LIMIT %d, %d";
            $result = $wpdb->get_results($wpdb->prepare($sql, $group_id, $start, $items), ARRAY_A);
        }

        return $result;
    }

    /**
     * Get documents list for the 'newest' widget.
     *
     * @global wpdb $wpdb         WordPress database abstraction object.
     * @param  int  $num          The number of documents to retrieve.
     * @param  int  $group_filter The group ID filter (optional).
     * @param  int  $featured     Whether to filter by featured documents (optional).
     * @return array The list of documents for the newest widget.
     */
    public static function get_list_for_newest_widget($num, $group_filter = 0, $featured = 0) {
        global $wpdb;
        $bp = buddypress();
        if ($group_filter || $featured) {
            $sql = 'SELECT * FROM ' . BP_GROUP_DOCUMENTS_TABLE . ' WHERE 1=1 ';
            if ($group_filter) {
                $sql .= $wpdb->prepare('AND group_id = %d ', (int) $group_filter);
            }
            if ($featured && defined('BP_GROUP_DOCUMENTS_FEATURED') && BP_GROUP_DOCUMENTS_FEATURED) {
                $sql .= 'AND featured = 1 ';
            }
            $sql .= 'ORDER BY created_ts DESC LIMIT %d';
            $result = $wpdb->get_results($wpdb->prepare($sql, (int) $num), ARRAY_A);
        } else {
            $result = $wpdb->get_results($wpdb->prepare('SELECT d.* FROM ' . BP_GROUP_DOCUMENTS_TABLE . " d INNER JOIN {$bp->groups->table_name} g ON d.group_id = g.id WHERE g.status = 'public' ORDER BY created_ts DESC LIMIT %d", (int) $num), ARRAY_A);
        }
        return $result;
    }

    /**
     * Get documents list for the 'popular' widget.
     *
     * @global wpdb $wpdb         WordPress database abstraction object.
     * @param  int  $num          The number of documents to retrieve.
     * @param  int  $group_filter The group ID filter (optional).
     * @param  int  $featured     Whether to filter by featured documents (optional).
     * @return array The list of documents for the popular widget.
     */
    public static function get_list_for_popular_widget($num, $group_filter = 0, $featured = 0) {
        global $wpdb;
        $bp = buddypress();
        if ($group_filter || $featured) {
            $sql = 'SELECT * FROM ' . BP_GROUP_DOCUMENTS_TABLE . ' WHERE 1=1 ';
            if ($group_filter) {
                $sql .= $wpdb->prepare('AND group_id = %d ', (int) $group_filter);
            }
            if ($featured) {
                $sql .= 'AND featured = 1 ';
            }
            $sql .= 'ORDER BY download_count DESC LIMIT %d';
            $result = $wpdb->get_results($wpdb->prepare($sql, (int) $num), ARRAY_A);
        } else {
            $result = $wpdb->get_results($wpdb->prepare('SELECT d.* FROM ' . BP_GROUP_DOCUMENTS_TABLE . " d INNER JOIN {$bp->groups->table_name} g ON d.group_id = g.id WHERE g.status = 'public' ORDER BY download_count DESC LIMIT %d", (int) $num), ARRAY_A);
        }

        return $result;
    }

    /**
     * Retrieves a list of documents for the user groups widget.
     *
     * This function fetches documents from groups that the current user is a member of,
     * optionally filtering for featured documents.
     *
     * @global wpdb $wpdb     WordPress database abstraction object.
     * @param  int  $num      Number of documents to retrieve.
     * @param  bool $featured Whether to only retrieve featured documents. Default is false.
     * @return array An array of document rows or an empty array if no documents are found.
     * @since     0.5
     * @version   1.2.2
     * @author    stergatu
     * @changelog
     * - 1.2.2 - Improved SQL query for security and performance.
     * - 1.2.1 - 17/9/2013 - Fixed widget functionality bug (https://wordpress.org/support/topic/widget-functionality).
     * - 1.0 - 1/5/2013 - Initial version.
     */
    public static function get_list_for_usergroups_widget($num, $featured = false) {
        global $wpdb;

        $user_id = get_current_user_id();
        // Check if the current user has groups
        if (!$user_id || !bp_has_groups('user_id=' . $user_id)) {
            return array();
        }

        $user_groups = groups_get_user_groups($user_id);
        $group_ids = array_filter(array_map('absint', (array) $user_groups['groups'])); // Ensure group IDs are positive integers
        if (empty($group_ids)) {
            return array();
        }

        $sql = '
			SELECT *
			FROM ' . BP_GROUP_DOCUMENTS_TABLE . '
			WHERE group_id IN (' . implode(',', $group_ids) . ')
		';

        if ($featured && defined('BP_GROUP_DOCUMENTS_FEATURED') && BP_GROUP_DOCUMENTS_FEATURED) {
            $sql .= ' AND featured = 1';
        }

        $sql .= '
			ORDER BY created_ts DESC
			LIMIT %d
		';

        // Execute query
        $results = $wpdb->get_results($wpdb->prepare($sql, (int) $num), ARRAY_A);

        // Cache the results for 1 hour (3600 seconds)
        if ($results) {
            return $results;
        }

        return array();
    }

    /**
     * Creates the upload directory and an .htaccess file to protect it.
     *
     * @param  string $dir Directory path.
     * @return bool|void False if the directory path is unsafe.
     * @uses    wp_mkdir_p() to create the directory.
     * @uses    insert_with_markers() to create the .htaccess file with protection rules.
     * @since   version 0.5
     * @author  stergatu
     * @todo    Uncomment the insert_with_markers when ready.
     * @version 2, 13/5/2013
     */
    private function create_dir_or_htaccess($dir) {
        // Validate that the directory path is safe
        if (!empty($dir) && false === strpos($dir, '..') && false === strpos($dir, './')) {
            if (!file_exists($dir)) {
                wp_mkdir_p($dir);
            }

            // If .htaccess doesn't exist, create it with protection rules
            if (!file_exists($dir . '/.htaccess')) {
                $rules = array('Order Allow,Deny', 'Deny from all');
                insert_with_markers($dir . '/.htaccess', 'Buddypress Group Documents plugin', $rules);
            }
        } else {
            // If the directory path is not safe, return false
            return false;
        }
    }
}
