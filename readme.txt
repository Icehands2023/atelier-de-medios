=== Mediarbor – Media Folders and Categories ===
Contributors: ismaelgph
Tags: media library, folders, media folders, organize, page builder
Requires at least: 5.6
Tested up to: 7.1
Requires PHP: 7.2
Stable tag: 1.8.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Organize your media library in folders and subfolders, also inside the media window of Divi, Elementor and the block editor.

== Description ==

Mediarbor turns the media library into an ordered tree of folders and shows that same tree inside the media window used by page builders, so you never face a single pile of files again.

**Features**

* Folders and subfolders at any depth. Folders are virtual: file URLs never change, and by default deleting a folder does not delete its files (you can choose to delete them too).
* Folder tree inside the native media window used by Divi (including the Visual Builder), Elementor, the block editor and any plugin that uses the standard WordPress media picker.
* Drag and drop files onto folders, and folders onto folders.
* Drag a folder from your computer or an external drive onto the tree: folders, subfolders and names are recreated and every image is uploaded to its folder.
* Folder categories with colors, and filtering by category.
* Rename, move and delete folders from a context menu; search folders by name.
* Folder column and bulk action "Move to folder…" in the list view of the media library.
* Import your existing folders and file assignments from FileBird without modifying FileBird.
* Per-role permissions: choose who can create, rename and delete folders.
* Select several folders (Shift for a range, Ctrl/Cmd for single ones, or checkboxes) and delete them together; optionally delete their files too, in safe batches.
* Undo (button or Ctrl+Z) after deleting folders or moving folders and files.
* Manual folder order: drag a folder to the edge of another, or use Move up / Move down.
* Automatic upload rules: sort new files into folders by type, date, user or, with WooCommerce, by product.
* Tools tab: export and import the folder structure (JSON), delete empty folders and recount.
* Cached folder tree and counters for large libraries.
* Built-in user guide, settings page and a changelog tab.

The interface is in English and ready for translation through translate.wordpress.org.

Divi, Elementor and FileBird are mentioned only to describe compatibility; this plugin is not affiliated with or endorsed by their owners.

== Installation ==

1. Upload the plugin folder to `/wp-content/plugins/` or install it from the Plugins screen.
2. Activate the plugin.
3. Go to Media → Library and create your first folder with the "+" button, or open Media → Mediarbor for the guide and settings.

== Frequently Asked Questions ==

= If I delete a folder, do I lose images? =

Not by default. When you delete a folder, its files move to "No folder" and its subfolders move up one level. Only if you tick the option "Also delete the files in these folders and their subfolders" in the confirmation dialog are the files permanently deleted; the dialog states this clearly and that option is off by default.

= Do my image URLs change? =

No. Folders are an organization layer; files stay where they are on the server.

= Can a file be in two folders? =

No, a file belongs to a single folder. Use folder categories to group folders in other ways.

= Can I import my FileBird folders? =

Yes. Open Media → Mediarbor → "Import from FileBird". Make a database backup first and start with the analysis step.

= What happens to my data when I uninstall? =

Nothing is deleted unless you enable the option "delete data on uninstall" in the settings; it removes the plugin's folders, categories and settings only. The uninstall never deletes media files.

== Screenshots ==

1. Folder tree inside the Media Library, with color categories, favorites and file counters.
2. Context menu of a folder: new subfolder, rename, color, category, move and delete.
3. Tools tab: export and import the structure, empty folders, counters and missing files.
4. Settings: automatic upload rules, folder order, page builders and roles.
5. Deleting a folder: its files are kept unless you tick the option to delete them too, and the action can be undone.

== Changelog ==

= 1.8.0 =
* New: English source strings with translations for Spanish, French, German, Italian, Portuguese, Catalan and Basque; the plugin follows the WordPress language.
* New: accessibility: WAI-ARIA tree, arrow-key navigation and keyboard-operable menus.
* New: move several selected folders at once.
* New: own color per folder and a Favorites block at the top of the tree.
* New: choose which roles can manage folders.
* New: Tools: find library entries whose file is missing on the server.
* Improved: importing from the computer can be paused, cancelled and retried; files that already exist in the folder are skipped; the list view refreshes without reloading.

= 1.7.0 =
* New: undo (button and Ctrl+Z) for deleted folders and moved folders or files.
* New: manual folder order (drag to the edge of a folder, or Move up / Move down).
* New: automatic upload rules (by type, date, user or WooCommerce product).
* New: Tools tab with structure export/import, empty-folder cleanup and recount.
* Improved: deleting folders together with their files runs in batches with progress.
* Improved: folder tree and counters are cached and only rebuilt when something changes.

= 1.6.1 =
* Fix: dragging files from the computer now works in the list view of the Media Library (they are uploaded to the folder under the cursor, or the current one).

= 1.6.0 =
* New: select several folders (Shift for a range, Ctrl/Cmd for individual ones, or checkboxes) and delete them at once.

= 1.5.0 =
* Code reviewed with Plugin Check; internal identifier renamed to mediarbor.

= 1.4.0 =
* New: "Novedades" tab with the changelog of the latest versions.

= 1.3.0 =
* New: drag folders from your computer onto the tree to import them with their structure and names.

= 1.2.1 =
* Fixed: the folder tree was cut off in the media grid when opening a folder with few files.

= 1.1.1 =
* Fixed: thumbnails overlapped the folder sidebar in the media window.

= 1.1.0 =
* New: import from FileBird.

= 1.0.0 =
* Initial release.

== Upgrade Notice ==

= 1.8.0 =
Adds accessibility, translations, per-folder colors, favorites, role permissions and a more robust import.

= 1.7.0 =
Adds undo, manual folder order, upload rules, structure export/import and a faster cached tree.

= 1.6.1 =
Fixes dragging files from the computer in the Media Library list view.

= 1.6.0 =
Adds multi-selection and bulk deletion of folders.

= 1.5.0 =
The plugin folder and main file were renamed to mediarbor. Reinstall once if you installed an earlier version manually.
