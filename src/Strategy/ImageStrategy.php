<?php

declare(strict_types=1);

namespace Drupal\leap_file_manager\Strategy;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\file\FileInterface;
use Drupal\image\ImageDerivativeUtilities;
use Drupal\media\MediaInterface;

/**
 * Handles processing for Image and SVG media types.
 *
 * This strategy ensures that image dimensions are recalculated and
 * image styles are flushed when a physical file is replaced.
 */
final class ImageStrategy extends MediaStrategyBase {

  /**
   * Constructs an ImageStrategy.
   *
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entityTypeManager
   *   The entity type manager.
   * @param \Drupal\Core\Config\ConfigFactoryInterface $configFactory
   *   The config factory.
   * @param \Drupal\image\ImageDerivativeUtilities $imageDerivativeUtilities
   *   The image derivative utilities service.
   */
  public function __construct(
    EntityTypeManagerInterface $entityTypeManager,
    ConfigFactoryInterface $configFactory,
    private readonly ImageDerivativeUtilities $imageDerivativeUtilities,
  ) {
    parent::__construct($entityTypeManager, $configFactory);
  }

  /**
   * {@inheritdoc}
   */
  public function applies(string $field_type): bool {
    return in_array($field_type, ['image', 'svg_image_field'], TRUE);
  }

  /**
   * {@inheritdoc}
   */
  public function mergeMetadata(array $original_data, MediaInterface $entity): array {
    // Keep existing metadata (focal point, alt, title) but drop width and
    // height so preSaveProcess() rescans the new file's dimensions.
    $merged_data = $original_data;
    unset($merged_data['width'], $merged_data['height']);

    return $merged_data;
  }

  /**
   * {@inheritdoc}
   */
  public function preSaveProcess(MediaInterface $entity): void {
    // Re-run the source image field's preSave() so ImageItem recalculates
    // width and height after mergeMetadata() cleared them.
    $source_field = $entity->getSource()->getConfiguration()['source_field'] ?? '';
    if ($source_field !== '' && $entity->hasField($source_field)) {
      $entity->get($source_field)->preSave();
    }

    parent::preSaveProcess($entity);
  }

  /**
   * {@inheritdoc}
   */
  public function postProcess(MediaInterface $entity, FileInterface $active_file): void {
    // Flush all generated Image Style derivatives from public://styles.
    $uri = $active_file->getFileUri();
    if ($uri) {
      $this->imageDerivativeUtilities->pathFlush($uri);
    }
  }

}
