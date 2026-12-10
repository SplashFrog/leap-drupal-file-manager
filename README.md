# Leap File Manager

Replace a media file in Drupal and keep its URL.

When you replace a file in core Drupal, the new upload gets a new name
(`report_0.pdf`), so links, bookmarks and search results that point at the old
URL break. Leap File Manager overwrites the file in place instead. The
replacement stays private until the media is published, and a cache-busting
query string makes browsers and CDNs pick up the new version.

For a full description of the module, visit the
[project page](https://github.com/SplashFrog/leap-drupal-file-manager).

Submit bug reports and feature suggestions, or track changes, in the
[issue queue](https://github.com/SplashFrog/leap-drupal-file-manager/issues).


## Table of contents

- Requirements
- Installation
- Configuration
- Security
- How it works
- Tests
- Maintainers


## Requirements

- Drupal core `^11.3` and PHP 8.3 or later.
- Core modules: Media, File and Content Moderation.
- A private file system (`private://`) is strongly recommended. See
  [Security](#security).


## Installation

1. Require the module with Composer:

   ```bash
   composer require splashfrog/leap_file_manager
   ```

2. Enable it:

   ```bash
   drush en leap_file_manager
   ```

3. Apply the recipe that attaches the module's fields to the Audio, Document,
   Image and Video media types. Run this from your web root (the folder that
   holds `index.php`):

   ```bash
   drush recipe modules/contrib/leap_file_manager/recipes/leap_file_manager
   ```

The module only manages media types that have the `field_leap_staged_file`
field, so nothing changes for other media types.


## Configuration

Go to *Configuration > Media > Leap File Manager*
(`/admin/config/media/leap-file-manager`). The page needs the *Administer Leap
File Manager* permission.

- **Use Private File System**: store staged replacements and unpublished files
  in `private://`. Configure `$settings['file_private_path']` in
  `settings.php` first.
- **Public Fallback Path**: the folder inside `public://` that is used when the
  private file system is off or not configured. Letters, numbers, hyphens and
  underscores only, with `/` between folder names.


## Security

With the private file system, unpublished and archived files are served only
through Drupal's access checks.

Without it, they move to the public fallback folder. The module writes core's
deny-all `.htaccess` file there, which Apache honors. Other web servers, such as
nginx, ignore `.htaccess` and serve these files to anyone who knows the URL.
The status report shows a warning while the fallback is in use. Configure the
private file system on any site where unpublished files must stay private.


## How it works

### Fields

| Field | Purpose |
| :--- | :--- |
| `field_leap_staged_file` | Holds the replacement until it is published. Its presence opts a media type in. |
| `field_leap_keep_original` | Keep the current file name when replacing (on by default). |
| `field_leap_rename_file` | Rename the file on disk. |

### The edit form

On a managed media item's edit form, the module:

- hides the *Remove* button on the current file, so editors cannot delete the
  live file by accident;
- adds a *Replace File* section with an upload field;
- checks the upload against the source field's allowed extensions, maximum size
  and (for images) image rules, using core's file validators.

### Saving

1. **Staging.** An upload is saved under the secure location with a name that is
   free on disk and in `file_managed`, so it can never overwrite another file.
   A draft only references the staged file; the live file is untouched.
2. **Publishing.** The staged file replaces the live one under the original
   name (or the new name, if one was entered). The previous file is deleted
   only after the replacement is in place.
3. **Visibility.** Every save moves the file to match the moderation state:
   public when published, secure otherwise.
4. **Clean-up.** The old file record is deleted, image style derivatives are
   flushed and, when the Purge module is installed, the file URL is queued for
   CDN invalidation.

Every move checks whether another file record already owns the destination. If
one does, the file gets the next free `_N` name and a warning is logged, instead
of taking over that record.

### Transfer engines

- `DrupalNativeTransfer` uses core's file repository. It is used when the
  private file system is on and available.
- `ManualTransfer` renames files on disk and updates the `file_managed` row
  directly through the database API. It is used with the public fallback, where
  core's move would re-use or delete the record at the destination.

### Cache busting

Images and file links get a `?v=<modification time>` query string, so browsers
and CDNs fetch the new file even though its name did not change.

### Replacing retires the previous file

A revision stores only a file ID, so earlier revisions keep their text and
metadata but not their file. Reverting to a revision from before a replacement
keeps the current file and shows the editor a warning. To bring back an older
file, upload it as a new replacement.


## Tests

The kernel test runs every scenario against both transfer engines and needs no
site configuration. Tests are left out of the Composer package, so place a git
clone of this repository at `modules/contrib/leap_file_manager` in a Drupal
site, then run this from the web root:

```bash
SIMPLETEST_DB=sqlite://localhost//tmp/leap-kernel.sqlite \
  ../vendor/bin/phpunit -c core/phpunit.xml.dist \
  modules/contrib/leap_file_manager/tests/src/Kernel/MediaFileManagerTest.php
```


## Maintainers

- Michael Palmer, [Splash Frog](https://splashfrog.com)
