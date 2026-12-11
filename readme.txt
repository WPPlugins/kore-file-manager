=== Kore File Manager ===
Contributors: koretheme
Tags: file manager, files, dashboard, admin
Requires at least: 6.4
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 2.0.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Browse WordPress files with folder navigation, filename search, text previews, downloads, and controlled deletion.

== Description ==

Kore File Manager gives site administrators a file browser inside WordPress. It works on its own and can also connect to the Kore Tools app library.

Features:

* Folder tree, quick locations, and breadcrumbs.
* Search filenames in the current folder.
* Sort and paginate folder listings.
* Preview supported text files and download supported files.
* Copy relative file paths.
* Preview eligible deletions and confirm them by typing the exact item name.

= Access and file protection =

Access requires the manage_options capability and super-admin status. On a single-site installation, this normally means an administrator. On multisite, access is restricted to super administrators.

Hidden and sensitive paths, traversal, general symbolic links, and unsupported downloads are blocked. Deletion is restricted to descendants of the kore-file-manager folder inside the current site's WordPress uploads directory. Its root folder and all plugin/theme code are protected regardless of activation status or multisite site. Configured uploads, content, plugin, and theme locations are available through WordPress location shortcuts, including custom or external directories.

Deletion is permanent. It is limited to eligible items within the plugin's own uploads folder, with a maximum of 2,000 items, 32 folder levels, and 512 MB per selection. A failed deletion can leave a selection partially deleted. Keep a current backup and test on staging before use. These protections do not replace server permissions or backups.

= Optional Pro add-on =

The separately distributed Kore File Manager Pro add-on adds recursive filename search, ZIP downloads, and storage reports. The free plugin works independently and does not expire. Premium implementation code is not included in this package. Controls marked PRO explain these optional features when the add-on is not active.

= Privacy =

This plugin does not send file contents or usage data to an external service. Its assets are bundled locally and it uses WordPress Dashicons.

== Installation ==

1. Upload the kore-file-manager folder to /wp-content/plugins/, or upload the plugin ZIP through Plugins > Add New > Upload Plugin.
2. Activate Kore File Manager.
3. Open Kore File Manager in the admin menu. If connected to Kore Tools, open it from that menu instead.

== Frequently Asked Questions ==

= Do I need Kore Tools or the Pro add-on? =

No. The free file browser works as a standalone plugin.

= Can I edit or upload files? =

No. This release provides browsing, supported text previews, supported downloads, and controlled deletion. It does not provide file editing or uploads.

= Can I restore a deleted file? =

The plugin does not have a recycle bin. Restore deleted files from your backup.

= Why are some files unavailable? =

Sensitive paths, linked or special files, unsupported file types, and server permissions can prevent access. Deletion has additional restrictions to protect the installation.

== Changelog ==

= 2.0.1 =
* Validate all request fields before passing them to optional add-ons.
* Use configured WordPress directory locations and support custom upload paths.
* Restrict deletion to the current site's uploads/kore-file-manager folder; protect all plugin and theme code across multisite sites.

= 2.0.0 =
* File browser with folder navigation, filename search, previews, downloads, and controlled deletion.
* Shared Kore application header and optional Kore Tools integration.
* Optional integration with the separately distributed Pro add-on.

== Upgrade Notice ==

= 2.0.1 =
Deletion is now restricted to descendants of kore-file-manager within the current site's uploads directory. All other locations are read-only. Back up your site before upgrading.
