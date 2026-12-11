<?php
/**
 * Plugin Name: Kore File Manager
 * Description: Windows Explorer–style browser for the WordPress installation with controlled deletion.
 * Version: 2.0.1
 * Requires at least: 6.4
 * Text Domain: kore-file-manager
 * Requires PHP: 7.4
 * Author: kthemes
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Kore Tools App: kore-file-manager
 * Kore Tools Page: kore-file-manager
 * Kore Tools Icon: dashicons-portfolio
 */

defined('ABSPATH') || exit;

require_once __DIR__ . '/class-kore-file-manager-files.php';

final class Kore_File_Manager {
    private const ACTION = 'kore_file_manager_read';
    private const DELETE_ACTION = 'kore_file_manager_delete';
    private const CAPABILITY = 'manage_options';
    private const SLUG = 'kore-file-manager';
    private const VERSION = '2.0.1';
    private static $page_hook = '';
    private const PREVIEW_LIMIT = 256 * 1024;

    public static function register() {
        add_action('admin_menu', [__CLASS__, 'menu'], 20);
        add_action('network_admin_menu', [__CLASS__, 'menu'], 20);
        add_action('admin_enqueue_scripts', [__CLASS__, 'assets']);
        add_action('wp_ajax_' . self::ACTION, [__CLASS__, 'request']);
    }

    private static function allowed() {
        return current_user_can(self::CAPABILITY) && is_super_admin();
    }

    public static function menu() {
        if (self::allowed()) {
            $parent = is_callable(['Kore_Tools', 'menu_parent']) ? Kore_Tools::menu_parent('kore-file-manager', plugin_basename(__FILE__)) : '';
            self::$page_hook = $parent
                ? add_submenu_page($parent, 'Kore File Manager', 'Kore File Manager', self::CAPABILITY, self::SLUG, [__CLASS__, 'page'])
                : add_menu_page('Kore File Manager', 'Kore File Manager', self::CAPABILITY, self::SLUG, [__CLASS__, 'page'], 'dashicons-portfolio');
        }
    }

    public static function assets($hook) {
        if ($hook !== self::$page_hook || !self::allowed()) {
            return;
        }

        wp_enqueue_style(self::SLUG, plugins_url('assets/explorer.css', __FILE__), [], self::VERSION);
        wp_enqueue_style('kore-file-manager-header', plugins_url('assets/kore-header.css', __FILE__), [self::SLUG], filemtime(__DIR__ . '/assets/kore-header.css'));
        wp_enqueue_script(self::SLUG, plugins_url('assets/explorer.js', __FILE__), [], filemtime(__DIR__ . '/assets/explorer.js'), true);
    }

    public static function page() {
        if (!self::allowed()) {
            wp_die('You do not have permission to browse these files.', '', ['response' => 403]);
        }
        ?>
        <div class="wrap kore-fm kore-shell" id="kore-fm"
            data-pro="<?php echo class_exists('Kore_File_Manager_Pro') ? 'true' : 'false'; ?>"
            data-zip="<?php echo class_exists('ZipArchive') ? 'true' : 'false'; ?>"
            data-endpoint="<?php echo esc_url(admin_url('admin-ajax.php')); ?>"
            data-action="<?php echo esc_attr(self::ACTION); ?>"
            data-nonce="<?php echo esc_attr(wp_create_nonce(self::ACTION)); ?>"
            data-delete-nonce="<?php echo esc_attr(wp_create_nonce(self::DELETE_ACTION)); ?>">
            <header class="kore-header" data-kore-tool="kore-file-manager"><h1 class="kore-logo"><span class="kore-mark">KORE</span><span class="kore-title">File Manager</span><span class="kore-version">v<?php echo esc_html(self::VERSION); ?></span></h1><details class="kore-actions"><summary aria-label="Quick actions" title="Quick actions">☰</summary><nav aria-label="Quick actions"><a href="<?php echo esc_url(admin_url('admin.php?page=kore-tools')); ?>">Kore Tools library</a><a href="<?php echo esc_url(admin_url()); ?>">WordPress Dashboard</a></nav></details></header>
            <p class="kore-fm-hint">Deletion is limited to files inside the kore-file-manager folder in this site's uploads directory. Other locations are browse-only.</p>
            <div class="kore-fm-intro"><div><span class="kore-fm-eyebrow">YOUR WORDPRESS WORKSPACE</span><p>Everything in its place.</p><span>Explore your files with clarity and control.</span></div><span class="kore-fm-edition"><?php echo class_exists('Kore_File_Manager_Pro') ? 'PRO EDITION' : 'FREE EDITION'; ?></span></div>
            <div class="kore-fm-commandbar"><div><button type="button" data-tool="storage"><span class="dashicons dashicons-chart-pie" aria-hidden="true"></span> Storage report <small>PRO</small></button><button type="button" data-tool="zip"><span class="dashicons dashicons-media-archive" aria-hidden="true"></span> Download ZIP <small>PRO</small></button><span class="kore-fm-selection">Select files to bundle</span></div><label class="kore-fm-recursive"><input type="checkbox" data-tool="recursive"> Search subfolders <small>PRO</small></label></div>
            <div class="kore-fm-window">
                <div class="kore-fm-toolbar">
                    <button type="button" data-nav="back" aria-label="Back" title="Back">&#8592;</button>
                    <button type="button" data-nav="forward" aria-label="Forward" title="Forward">&#8594;</button>
                    <button type="button" data-nav="up" aria-label="Parent folder" title="Parent folder">&#8593;</button>
                    <button type="button" data-nav="refresh" aria-label="Refresh" title="Refresh">&#8635;</button>
                    <nav class="kore-fm-address" aria-label="Current folder"></nav>
                    <form class="kore-fm-search" role="search" aria-label="Files in this folder">
                        <input type="search" aria-label="Search this folder" placeholder="Search this folder" maxlength="160">
                    </form>
                </div>
                <div class="kore-fm-body">
                    <nav class="kore-fm-sidebar" aria-label="Folders">
                        <h2>QUICK ACCESS</h2><div class="kore-fm-shortcuts"><button type="button" data-location="">WordPress root</button><button type="button" data-location="@uploads">Media uploads</button><button type="button" data-location="@plugins">Plugins</button><button type="button" data-location="@themes">Themes</button></div><h2>FOLDERS</h2>
                        <div class="kore-fm-tree"></div>
                    </nav>
                    <div class="kore-fm-main">
                        <div class="kore-fm-table-wrap" role="region" aria-label="File details" tabindex="0">
                            <table>
                                <thead><tr>
                                    <th scope="col" class="kore-fm-check"><input type="checkbox" class="kore-fm-select-all" aria-label="Select downloadable files on this page"></th><th scope="col" data-column="name"><button type="button" data-sort="name">Name</button></th>
                                    <th scope="col" data-column="type"><button type="button" data-sort="type">Type</button></th>
                                    <th scope="col" data-column="modified"><button type="button" data-sort="modified">Date modified</button></th>
                                    <th scope="col" data-column="size"><button type="button" data-sort="size">Size</button></th>
                                    <th scope="col">Access</th>
                                    <th scope="col">Actions</th>
                                </tr></thead>
                                <tbody></tbody>
                            </table>
                        </div>
                        <div class="kore-fm-footer"><span class="kore-fm-protection"><span class="dashicons dashicons-shield" aria-hidden="true"></span> Protected access</span>
                            <p class="kore-fm-status" role="status" aria-live="polite"></p>
                            <div class="kore-fm-pages">
                                <button type="button" data-page="prev">Previous</button>
                                <button type="button" data-page="next">Next</button>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <noscript><p>Enable JavaScript to browse files.</p></noscript>
            <div class="kore-fm-context" id="kore-fm-context" role="group" aria-label="File actions" hidden></div>
            <dialog class="kore-fm-dialog" aria-labelledby="kore-fm-dialog-title">
                <div class="kore-fm-dialog-heading">
                    <h2 id="kore-fm-dialog-title"></h2>
                    <form method="dialog"><button type="submit" autofocus>Close</button></form>
                </div>
                <p class="kore-fm-preview-status" role="status"></p>
                <div class="kore-fm-dialog-content" hidden></div><pre tabindex="0" aria-label="File contents" hidden></pre>
            </dialog>
        </div>
        <?php
    }

    public static function request() {
        nocache_headers();

        $method = isset($_SERVER['REQUEST_METHOD']) && is_string($_SERVER['REQUEST_METHOD']) ? sanitize_text_field(wp_unslash($_SERVER['REQUEST_METHOD'])) : '';
        if ($method !== 'POST') {
            wp_send_json_error(['message' => 'This request requires POST.'], 405);
        }

        $operation = isset($_POST['operation']) && is_string($_POST['operation']) ? sanitize_key(wp_unslash($_POST['operation'])) : '';
        $nonce_action = in_array($operation, ['delete', 'delete_preview'], true) ? self::DELETE_ACTION : self::ACTION;
        if (!self::allowed() || !check_ajax_referer($nonce_action, 'nonce', false)) {
            wp_send_json_error(['message' => 'Access denied. Refresh this page and try again.'], 403);
        }

        try {
            $uploads = wp_upload_dir(null, false);
            if ($uploads['error']) { throw new RuntimeException('The uploads location is unavailable.', 503); }
            $files = new Kore_File_Manager_Files(ABSPATH, self::locations(), $uploads['basedir']);
            $path = self::input('path');
            $files->validate_path($path);

            switch ($operation) {
                case 'recursive':
                case 'storage':
                case 'zip':
                    if (!class_exists('Kore_File_Manager_Pro')) {
                        throw new RuntimeException('This feature requires the Kore File Manager Pro add-on.', 403);
                    }
                    $query = self::input('query');
                    $page = self::input('page');
                    $paths = self::input('paths');
                    foreach (json_decode($paths, true) as $selected_path) { $files->validate_path($selected_path); }
                    Kore_File_Manager_Pro::dispatch($files, $operation, $path, $query, $page, $paths);
                    break;
                case 'list':
                case 'folders':
                    $result = $files->listing(
                        $path,
                        $operation === 'folders',
                        self::input('query'),
                        self::input('sort'),
                        self::input('direction'),
                        (int) self::input('page')
                    );
                    wp_send_json_success($result);
                    break;

                case 'preview':
                    $file = $files->open($path, true);
                    $content = stream_get_contents($file, self::PREVIEW_LIMIT + 1);
                    // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Close the verified stream used for bounded preview reads.
                    fclose($file);
                    if ($content === false) {
                        throw new RuntimeException('The file could not be read.', 403);
                    }
                    if (strpos($content, "\0") !== false) {
                        throw new RuntimeException('This file does not contain previewable text.', 415);
                    }
                    wp_send_json_success([
                        'content' => wp_check_invalid_utf8(substr($content, 0, self::PREVIEW_LIMIT), true),
                        'truncated' => strlen($content) > self::PREVIEW_LIMIT,
                    ]);
                    break;

                case 'download':
                    self::download($files->open($path, false), basename($path));
                    break;

                case 'delete_preview':
                    $plan = $files->delete_plan($path, self::input('revision'));
                    unset($plan['items']);
                    wp_send_json_success($plan);
                    break;
                case 'delete':
                    wp_send_json_success($files->delete($path, self::input('revision'), self::input('token'), self::input('confirmation')));
                    break;

                default:
                    throw new RuntimeException('Unknown file operation.', 400);
            }
        } catch (RuntimeException $error) {
            wp_send_json_error(['message' => $error->getMessage()], $error->getCode() ?: 500);
        }
    }

    private static function locations() {
        $uploads = wp_upload_dir(null, false);
        return [
            '@content' => WP_CONTENT_DIR,
            '@plugins' => WP_PLUGIN_DIR,
            '@themes' => get_theme_root(),
            '@uploads' => $uploads['error'] ? '' : $uploads['basedir'],
        ];
    }

    private static function sanitize_paths_json($json) {
        if (strlen($json) > 220000) { throw new RuntimeException('File selection is too large.', 400); }
        $paths = json_decode($json, true);
        if (!is_array($paths) || array_values($paths) !== $paths || count($paths) > 50) { throw new RuntimeException('Invalid file selection.', 400); }
        foreach ($paths as &$path) {
            if (!is_string($path) || $path === '' || sanitize_text_field($path) !== $path) { throw new RuntimeException('Invalid selected path.', 400); }
            $path = Kore_File_Manager_Files::validate_relative_path(sanitize_text_field($path));
        }
        unset($path);
        return wp_json_encode($paths);
    }

    private static function input($key) {
        // request() verifies the appropriate nonce before reading operation payloads.
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Central nonce check in request() precedes all calls.
        if (!isset($_POST[$key])) { return $key === 'page' ? 1 : ($key === 'paths' ? '[]' : ''); }
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Central nonce check in request().
        if (!is_string($_POST[$key])) { throw new RuntimeException('Invalid request field.', 400); }
        // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitize_paths_json validates JSON structure and sanitizes every selected path before returning canonical JSON.
        $value = $key === 'paths' ? self::sanitize_paths_json(wp_unslash($_POST[$key])) : sanitize_text_field(wp_unslash($_POST[$key]));
        // Reject changed filenames rather than selecting a different item after sanitization.
        // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Compare only against the sanitized value; raw text is never used as a path.
        if (in_array($key, ['path', 'confirmation'], true) && $value !== wp_unslash($_POST[$key])) { throw new RuntimeException('Unsupported characters in filename.', 400); }
        switch ($key) {
            case 'path':
                return Kore_File_Manager_Files::validate_relative_path($value);
            case 'query':
                if (strlen($value) > 640) { throw new RuntimeException('Search text is too long.', 400); }
                return $value;
            case 'page':
                if (!preg_match('/^[0-9]{1,6}$/D', $value) || (int) $value < 1) { throw new RuntimeException('Invalid page number.', 400); }
                return absint($value);
            case 'sort':
                if (!in_array($value, ['name', 'type', 'modified', 'size'], true)) { throw new RuntimeException('Invalid sort field.', 400); }
                return $value;
            case 'direction':
                if (!in_array($value, ['asc', 'desc'], true)) { throw new RuntimeException('Invalid sort direction.', 400); }
                return $value;
            case 'revision':
            case 'token':
                if (!preg_match('/^[a-f0-9]{64}$/D', $value)) { throw new RuntimeException('Invalid deletion token.', 400); }
                return $value;
            case 'confirmation':
                if ($value === '' || strpos($value, '/') !== false) { throw new RuntimeException('Invalid confirmation.', 400); }
                return Kore_File_Manager_Files::validate_relative_path($value);
            case 'paths':
                return $value;
        }
        throw new RuntimeException('Unknown request field.', 400);
    }

    private static function download($file, $name) {
        $fallback = preg_replace('/[^a-zA-Z0-9._-]/', '_', $name);
        header('Content-Type: application/octet-stream');
        header('Content-Disposition: attachment; filename="' . $fallback . '"; filename*=UTF-8\'\'' . rawurlencode($name));
        header('X-Content-Type-Options: nosniff');
        fpassthru($file);
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Close the verified download stream without buffering the entire file.
        fclose($file);
        exit;
    }
}

Kore_File_Manager::register();
