<?php

declare(strict_types=1);

namespace Drupal\leap_file_manager\Hook;

use Drupal\Core\File\FileSystemInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Url;
use Drupal\file\FileInterface;

/**
 * Theme preprocess hook implementations for Leap File Manager.
 */
final class ThemeHooks {

  /**
   * Constructs a ThemeHooks object.
   *
   * @param \Drupal\Core\File\FileSystemInterface $fileSystem
   *   The file system service.
   */
  public function __construct(
    private readonly FileSystemInterface $fileSystem,
  ) {}

  /**
   * Implements hook_preprocess_HOOK() for image templates.
   *
   * Appends a cache-busting modification timestamp (?v=[mtime]) to local image
   * URLs so browsers and CDNs fetch in-place replacements. For image style
   * derivatives, the timestamp comes from the source file.
   */
  #[Hook('preprocess_image')]
  public function preprocessImage(array &$variables): void {
    $uri = $variables['uri'] ?? NULL;
    if (!is_string($uri) || (!str_starts_with($uri, 'public://') && !str_starts_with($uri, 'private://'))) {
      return;
    }

    $source_uri = $uri;
    if (preg_match('#^(public|private)://styles/[^/]+/(public|private)/(.*)$#', $uri, $matches)) {
      $source_uri = $matches[2] . '://' . $matches[3];
    }

    $real_path = $this->fileSystem->realpath($source_uri);
    $src = (string) ($variables['attributes']['src'] ?? '');
    if ($real_path && file_exists($real_path) && $src !== '') {
      $mtime = filemtime($real_path);
      $separator = str_contains($src, '?') ? '&v=' : '?v=';
      $variables['attributes']['src'] = $src . $separator . $mtime;
    }
  }

  /**
   * Implements hook_preprocess_HOOK() for file_link templates.
   *
   * Appends a cache-busting modification timestamp to public file links so
   * browsers and CDNs recognize in-place replacements.
   */
  #[Hook('preprocess_file_link')]
  public function preprocessFileLink(array &$variables): void {
    $file = $variables['file'] ?? NULL;
    if (!$file instanceof FileInterface || !str_starts_with($file->getFileUri(), 'public://')) {
      return;
    }

    $real_path = $this->fileSystem->realpath($file->getFileUri());
    $url = $variables['link']['#url'] ?? NULL;
    if ($real_path && file_exists($real_path) && $url instanceof Url) {
      $options = $url->getOptions();
      $options['query']['v'] = filemtime($real_path);
      $url->setOptions($options);
    }
  }

}
