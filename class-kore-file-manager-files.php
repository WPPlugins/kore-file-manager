<?php

defined('ABSPATH') || exit;

final class Kore_File_Manager_Files {
    private const PAGE_SIZE = 100;
    private const MATCH_LIMIT = 15000;

    private const TEXT_EXTENSIONS = [
        'php', 'phtml', 'inc', 'js', 'mjs', 'cjs', 'ts', 'jsx', 'tsx', 'css', 'scss',
        'html', 'htm', 'txt', 'md', 'json', 'xml', 'yaml', 'yml', 'po', 'svg',
    ];

    private const BINARY_EXTENSIONS = [
        'avif', 'gif', 'ico', 'jpeg', 'jpg', 'png', 'webp', 'pdf', 'docx', 'xlsx', 'pptx',
        'mp3', 'mp4', 'ogg', 'wav', 'webm', 'woff', 'woff2', 'ttf', 'mo',
    ];

    private $root;
    private $mounts = [];
    private $delete_root;
    private $protected_roots = [];
    private $filesystem;

    public function __construct($root, array $mounts = [], $uploads = null) {
        $resolved = realpath($root);
        if ($resolved === false || !is_dir($resolved)) {
            throw new RuntimeException('The WordPress installation folder is unavailable.', 503);
        }
        require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-base.php';
        require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-direct.php';
        // Use local operations: canonical paths and inode checks must refer to this server.
        $this->filesystem = new WP_Filesystem_Direct(null);
        $this->root = $resolved;
        foreach ($mounts as $alias => $directory) {
            if (!in_array($alias, ['@content', '@uploads', '@plugins', '@themes'], true)) { throw new RuntimeException('Invalid folder alias.', 500); }
            $target = $directory ? realpath($directory) : false;
            if ($target !== false && is_dir($target)) { $this->mounts[$alias] = $target; }
        }
        $upload_root = $uploads ? realpath($uploads) : false;
        $this->delete_root = $upload_root !== false ? rtrim(wp_normalize_path($upload_root), '/') . '/kore-file-manager' : null;
        // Never delete plugin/theme code, regardless of which multisite site activates it.
        global $wp_theme_directories;
        foreach (array_merge([WP_PLUGIN_DIR, WPMU_PLUGIN_DIR, get_theme_root()], array_intersect_key($mounts, ['@plugins' => true, '@themes' => true]), (array) $wp_theme_directories) as $directory) {
            $target = realpath($directory);
            if ($target !== false) { $this->protected_roots[] = $target; }
        }

    }

    public function listing($relative, $folders_only, $query, $sort, $direction, $page) {
        $directory = $this->resolve($relative);
        if (!is_dir($directory)) {
            throw new RuntimeException('The selected path is a file.', 400);
        }

        $sort = in_array($sort, ['name', 'type', 'modified', 'size'], true) ? $sort : 'name';
        $direction = $direction === 'desc' ? -1 : 1;
        $query = substr($query, 0, 640);
        $entries = [];

        try {
            $iterator = new DirectoryIterator($directory);
        } catch (UnexpectedValueException $error) {
            throw new RuntimeException('This folder could not be opened.', 403);
        }

        foreach ($iterator as $item) {
            $name = $item->getFilename();
            if ($item->isDot() || ($query !== '' && stripos($name, $query) === false)) {
                continue;
            }

            $path = $relative === '' ? $name : $relative . '/' . $name;
            if ($folders_only && !$item->isDir()) {
                continue;
            }
            $entry = $this->describe($item, $path);
            if ($folders_only && (!$entry['folder'] || !$entry['open'])) {
                continue;
            }
            $entries[] = $entry;

            if (count($entries) > self::MATCH_LIMIT) {
                throw new RuntimeException('This folder has more than 15,000 matching items. Search by filename to narrow the list.', 422);
            }
        }

        if ($relative === '') {
            foreach ($this->mounts as $alias => $directory) {
                if ($query !== '' && stripos($alias, $query) === false) { continue; }
                $entries[] = ['name' => $alias, 'path' => $alias, 'folder' => true, 'open' => true, 'type' => 'WordPress location', 'size' => null, 'modified' => null, 'preview' => false, 'download' => false, 'protected' => false];
            }
        }

        usort($entries, static function ($left, $right) use ($sort, $direction) {
            if ($left['folder'] !== $right['folder']) {
                return $left['folder'] ? -1 : 1;
            }

            if ($sort === 'modified' || $sort === 'size') {
                $order = ($left[$sort] ?? -1) <=> ($right[$sort] ?? -1);
            } else {
                $order = strnatcasecmp($left[$sort], $right[$sort]);
            }

            return $direction * ($order ?: strnatcasecmp($left['name'], $right['name']) ?: strcmp($left['name'], $right['name']));
        });

        $count = count($entries);
        $pages = max(1, (int) ceil($count / self::PAGE_SIZE));
        $page = min($pages, max(1, $page));
        $entries = array_slice($entries, ($page - 1) * self::PAGE_SIZE, self::PAGE_SIZE);

        if (!$folders_only) {
            foreach ($entries as &$entry) {
                $entry['access'] = $this->access($entry);
            }
            unset($entry);
        }

        return ['entries' => $entries, 'count' => $count, 'page' => $page, 'pages' => $pages];
    }

    private function describe(DirectoryIterator $item, $path) {
        $name = $item->getFilename();
        $extension = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        $link = $item->isLink();
        $folder = !$link && $item->isDir();
        $file = !$link && $item->isFile();
        $protected = !$this->valid_segment($name) || $this->protected_segment($name) || ($link && !$folder);
        $stat = @lstat($item->getPathname());
        $readable_type = $file && !$protected && $this->regular_file($stat);
        $preview = $readable_type && in_array($extension, self::TEXT_EXTENSIONS, true);
        $download = $preview || ($readable_type && in_array($extension, self::BINARY_EXTENSIONS, true));
        $type = $link ? 'Symbolic link' : ($extension === '' ? 'File' : strtoupper($extension) . ' file');
        if ($folder) {
            $type = $link ? 'Folder link' : 'Folder';
        }

        return [
            'name' => wp_check_invalid_utf8($name, true),
            'path' => $this->valid_segment($name) ? $path : '',
            'folder' => $folder,
            'open' => $folder && !$protected,
            'type' => $type,
            'size' => $file && $stat !== false ? $stat['size'] : null,
            'modified' => $stat !== false ? $stat['mtime'] : null,
            'preview' => $preview,
            'download' => $download,
            'protected' => $protected,
        ];
    }

    private function access(array &$entry) {
        if ($entry['protected']) {
            $entry['delete_reason'] = 'Protected item';
            return 'Protected';
        }

        try {
            $path = $this->resolve($entry['path']);
            $stat = @lstat($path);
            if ($this->can_delete($entry['path'], $path, $stat)) {
                $entry['delete_revision'] = $this->revision($stat);
            } else {
                $entry['delete_reason'] = 'Only items inside this site\'s uploads/kore-file-manager folder can be deleted; its root and plugin/theme code are protected.';
            }
            return $this->filesystem->is_writable($path) ? 'Writable' : 'Read only';
        } catch (RuntimeException $error) {
            $entry['open'] = $entry['preview'] = $entry['download'] = false;
            return 'Unavailable';
        }
    }

    public function delete_plan($relative, $revision) {
        $path = $this->resolve($relative);
        $stat = @lstat($path);
        if (!$this->can_delete($relative, $path, $stat)) {
            throw new RuntimeException('Delete is unavailable for this item or its parent folder is read-only.', 403);
        }
        if (!hash_equals($this->revision($stat), $revision)) {
            throw new RuntimeException('This item changed. Refresh the folder before deleting it.', 409);
        }

        $items = []; $bytes = 0;
        $walk = function ($relative, $depth) use (&$walk, &$items, &$bytes) {
            if ($depth > 32 || count($items) >= 2000) { throw new RuntimeException('Delete is limited to 2,000 items and 32 folder levels. Choose a smaller folder.', 422); }
            $path = $this->resolve($relative); $stat = @lstat($path);
            if (!$this->can_delete($relative, $path, $stat)) { throw new RuntimeException('The selection contains a protected or read-only item. Nothing was deleted.', 403); }
            $folder = ($stat['mode'] & 0170000) === 0040000;
            if (!$folder && !$this->regular_file($stat)) { throw new RuntimeException('Linked or special files cannot be deleted.', 403); }
            $items[$relative] = ['folder' => $folder, 'revision' => $this->revision($stat), 'dev' => $stat['dev'], 'ino' => $stat['ino']];
            if ($folder) {
                $names = @scandir($path);
                if ($names === false) { throw new RuntimeException('A folder could not be inspected. Nothing was deleted.', 403); }
                foreach ($names as $name) { if ($name !== '.' && $name !== '..') { $walk($relative . '/' . $name, $depth + 1); } }
            } else {
                $bytes += $stat['size'];
                if ($bytes > 512 * 1024 * 1024) { throw new RuntimeException('A deletion preview is limited to 512 MB. Choose a smaller selection.', 422); }
                $hash = @hash_file('sha256', $path);
                if ($hash === false) { throw new RuntimeException('A file could not be inspected. Nothing was deleted.', 403); }
                $items[$relative]['hash'] = $hash;
            }
        };
        $walk($relative, 0);
        ksort($items);
        return ['path' => $relative, 'items' => $items, 'count' => count($items), 'bytes' => $bytes, 'token' => hash('sha256', wp_json_encode($items))];
    }

    public function delete($relative, $revision, $token = '', $confirmation = '') {
        $plan = $this->delete_plan($relative, $revision);
        if ($token === '' || !hash_equals($plan['token'], $token) || $confirmation !== basename($relative)) {
            throw new RuntimeException('The deletion preview changed or the confirmation did not match. Preview again before deleting.', 409);
        }
        $items = $plan['items'];
        uksort($items, static function ($a, $b) { return substr_count($b, '/') <=> substr_count($a, '/') ?: strcmp($b, $a); });
        $deleted = 0;
        foreach ($items as $name => $item) {
            try {
                $path = $this->resolve($name); $stat = @lstat($path);
                // Folder metadata changes as its own children are removed; recheck its identity instead.
                if (!$this->can_delete($name, $path, $stat) || $stat['dev'] !== $item['dev'] || $stat['ino'] !== $item['ino'] || (!$item['folder'] && (!hash_equals($item['revision'], $this->revision($stat)) || @hash_file('sha256', $path) !== $item['hash']))) { throw new RuntimeException('An item changed during deletion.', 409); }
                $ok = $this->filesystem->delete($path, false, $item['folder'] ? 'd' : 'f');
                if (!$ok) { throw new RuntimeException('The filesystem refused deletion or a folder gained new contents.', 409); }
                $deleted++;
            } catch (RuntimeException $error) { throw new RuntimeException(esc_html($error->getMessage() . ' Deleted ' . (int) $deleted . ' of ' . (int) $plan['count'] . ' items. Refresh the folder before continuing.'), 409); }
        }
        return ['deleted' => $deleted];
    }

    private function can_delete($relative, $path, $stat) {
        if ($stat === false || !$this->delete_root || is_link($this->delete_root)) { return false; }
        $root = realpath($this->delete_root);
        if ($root === false || !$this->inside($path, $root) || $this->same_path($path, $root)) { return false; }
        foreach ($this->protected_roots as $protected) {
            if ($this->inside($path, $protected)) { return false; }
        }
        if (!$this->filesystem->is_writable(dirname($path))) { return false; }

        $type = $stat['mode'] & 0170000;
        return $type === 0100000 || $type === 0040000;
    }

    private function revision(array $stat) {
        return hash('sha256', implode(':', [
            $stat['dev'], $stat['ino'], $stat['mode'], $stat['size'], $stat['mtime'], $stat['ctime'],
        ]));
    }

    public function open($relative, $preview) {
        $path = $this->resolve($relative);
        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        $allowed = $preview ? self::TEXT_EXTENSIONS : array_merge(self::TEXT_EXTENSIONS, self::BINARY_EXTENSIONS);
        $before = @lstat($path);
        if (!in_array($extension, $allowed, true) || !$this->regular_file($before)) {
            throw new RuntimeException('This file is protected or its type is unavailable for this action.', 403);
        }

        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- A stream is required for fstat identity checks and bounded reads; WP_Filesystem buffers whole files.
        $stream = @fopen($path, 'rb');
        if ($stream === false) {
            throw new RuntimeException('The file could not be opened.', 403);
        }

        try {
            $opened = fstat($stream);
            $resolved = $this->resolve($relative);
            $after = @lstat($resolved);
            if ($resolved !== $path || !$this->regular_file($opened) || !$this->regular_file($after)
                || $before['dev'] !== $opened['dev'] || $before['ino'] !== $opened['ino']
                || $after['dev'] !== $opened['dev'] || $after['ino'] !== $opened['ino']) {
                throw new RuntimeException('The file changed while opening. Refresh and try again.', 409);
            }
        } catch (RuntimeException $error) {
            // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Close the verified stream when identity validation fails.
            fclose($stream);
            throw $error;
        }

        return $stream;
    }

    private function regular_file($stat) {
        return $stat !== false && ($stat['mode'] & 0170000) === 0100000 && $stat['nlink'] <= 1;
    }

    private function resolve($relative) {
        if ($relative === '') {
            return $this->root;
        }

        if (strlen($relative) > 4096) {
            throw new RuntimeException('This file path is too long.', 400);
        }

        self::validate_relative_path($relative);
        $segments = explode('/', $relative);
        $path = $this->root;
        if (isset($this->mounts[$segments[0]])) { $path = $this->mounts[array_shift($segments)]; }
        elseif ($segments[0][0] === '@') { throw new RuntimeException('This WordPress location is unavailable.', 404); }
        clearstatcache(true);

        foreach ($segments as $segment) {
            if (!$this->valid_segment($segment)) {
                throw new RuntimeException('Invalid file path.', 400);
            }
            if ($this->protected_segment($segment)) {
                throw new RuntimeException('This item is protected.', 403);
            }

            $path = rtrim($path, '/\\') . DIRECTORY_SEPARATOR . $segment;

            if (is_link($path)) {
                throw new RuntimeException('This symbolic link is protected. Use the configured WordPress location shortcut for uploads.', 403);
            } elseif (!file_exists($path)) {
                throw new RuntimeException('This item no longer exists or is inaccessible.', 404);
            }
        }

        // A canonical match also catches platform-specific aliases and junctions.
        $canonical = realpath($path);
        if ($canonical === false || (DIRECTORY_SEPARATOR === '\\' ? strcasecmp($canonical, $path) !== 0 : $canonical !== $path)) {
            throw new RuntimeException('This path could not be verified.', 403);
        }

        return $canonical;
    }

    private function valid_segment($segment) {
        return $segment !== '' && $segment !== '.' && $segment !== '..'
            && strpbrk($segment, "/\\:") === false
            && !preg_match('/[\x00-\x1f\x7f]/', $segment)
            && preg_match('//u', $segment)
            && (DIRECTORY_SEPARATOR !== '\\' || !preg_match('/[ .]$/D', $segment));
    }

    public function validate_path($relative) {
        $this->resolve(self::validate_relative_path($relative));
        return $relative;
    }

    public static function validate_relative_path($relative) {
        if (!is_string($relative) || strlen($relative) > 4096 || !preg_match('//u', $relative)
            || preg_match('/[\x00-\x1f\x7f]/', $relative) || strpos($relative, '\\') !== false || strpos($relative, ':') !== false) {
            throw new RuntimeException('Invalid file path.', 400);
        }
        if ($relative === '') { return ''; }
        foreach (explode('/', $relative) as $segment) {
            if ($segment === '' || $segment === '.' || $segment === '..' || (DIRECTORY_SEPARATOR === '\\' && preg_match('/[ .]$/D', $segment))) {
                throw new RuntimeException('Invalid file path.', 400);
            }
        }
        return $relative;
    }

    private function same_path($left, $right) {
        $left = rtrim(wp_normalize_path($left), '/');
        $right = rtrim(wp_normalize_path($right), '/');
        return DIRECTORY_SEPARATOR === '\\' ? strcasecmp($left, $right) === 0 : $left === $right;
    }

    private function inside($path, $root) {
        $path = wp_normalize_path($path);
        $root = rtrim(wp_normalize_path($root), '/');
        if (DIRECTORY_SEPARATOR === '\\') { $path = strtolower($path); $root = strtolower($root); }
        return $path === $root || strpos($path, $root . '/') === 0;
    }

    private function protected_segment($segment) {
        return $segment[0] === '.'
            || preg_match('/(?:^|[-_.])(?:config|secrets?|credentials?|passwords?|passwd|tokens?|private|logs?|backups?|dumps?|debug)(?:[-_.]|$)/i', $segment)
            || preg_match('/\.(?:env|ini|conf|sql|log|bak|old|orig|pem|key|pfx|p12|sqlite3?)$/iD', $segment);
    }
}
