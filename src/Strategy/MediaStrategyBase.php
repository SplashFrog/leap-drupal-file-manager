<?php

declare(strict_types=1);

namespace Drupal\leap_file_manager\Strategy;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\media\MediaInterface;

/**
 * Base strategy providing shared thumbnail regeneration via public APIs.
 */
abstract class MediaStrategyBase implements MediaTypeStrategyInterface {

  /**
   * Constructs a MediaStrategyBase.
   *
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entityTypeManager
   *   The entity type manager.
   * @param \Drupal\Core\Config\ConfigFactoryInterface $configFactory
   *   The config factory.
   */
  public function __construct(
    protected readonly EntityTypeManagerInterface $entityTypeManager,
    protected readonly ConfigFactoryInterface $configFactory,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function preSaveProcess(MediaInterface $entity): void {
    $this->refreshThumbnail($entity);
  }

  /**
   * Refreshes the media thumbnail field from its source metadata.
   *
   * Media::prepareSave() runs before hook_media_presave(), so replacing the
   * source file during presave requires updating the thumbnail field directly.
   *
   * @param \Drupal\media\MediaInterface $entity
   *   The media entity whose thumbnail should be refreshed.
   */
  protected function refreshThumbnail(MediaInterface $entity): void {
    if (!$entity->hasField('thumbnail')) {
      return;
    }

    $source = $entity->getSource();
    $definition = $source->getPluginDefinition();

    $uri_attr = $definition['thumbnail_uri_metadata_attribute'] ?? 'thumbnail_uri';
    $thumbnail_uri = $source->getMetadata($entity, $uri_attr);
    if (!$thumbnail_uri) {
      $icon_base = (string) $this->configFactory->get('media.settings')->get('icon_base_uri');
      $default_icon = $definition['default_thumbnail_filename'] ?? 'generic.png';
      $thumbnail_uri = $icon_base . '/' . $default_icon;
    }

    $file_storage = $this->entityTypeManager->getStorage('file');
    $existing = $file_storage->loadByProperties(['uri' => $thumbnail_uri]);
    if ($existing) {
      $thumbnail_file = reset($existing);
    }
    else {
      /** @var \Drupal\file\FileInterface $thumbnail_file */
      $thumbnail_file = $file_storage->create(['uri' => $thumbnail_uri]);
      if ($owner = $entity->getOwner()) {
        $thumbnail_file->setOwner($owner);
      }
      $thumbnail_file->setPermanent();
      $thumbnail_file->save();
    }

    $width_attr = $definition['thumbnail_width_metadata_attribute'] ?? 'thumbnail_width';
    $height_attr = $definition['thumbnail_height_metadata_attribute'] ?? 'thumbnail_height';
    $alt = '';
    if (!empty($definition['thumbnail_alt_metadata_attribute'])) {
      $alt = $source->getMetadata($entity, $definition['thumbnail_alt_metadata_attribute']) ?? '';
    }

    $entity->set('thumbnail', [
      'target_id' => $thumbnail_file->id(),
      'width' => $source->getMetadata($entity, $width_attr),
      'height' => $source->getMetadata($entity, $height_attr),
      'alt' => $alt,
    ]);
    $entity->get('thumbnail')->preSave();
  }

}
