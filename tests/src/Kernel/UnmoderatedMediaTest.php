<?php

declare(strict_types=1);

namespace Drupal\Tests\leap_file_manager\Kernel;

use Drupal\Core\DependencyInjection\ContainerBuilder;
use Drupal\Core\File\FileSystemInterface;
use Drupal\Core\StreamWrapper\PrivateStream;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\file\Entity\File;
use Drupal\file\FileInterface;
use Drupal\KernelTests\KernelTestBase;
use Drupal\leap_file_manager\MediaFileManager;
use Drupal\media\Entity\Media;
use Drupal\media\MediaInterface;
use Drupal\Tests\media\Traits\MediaTypeCreationTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests Leap File Manager without Content Moderation installed.
 */
#[Group('leap_file_manager')]
#[RunTestsInSeparateProcesses]
final class UnmoderatedMediaTest extends KernelTestBase {

  use MediaTypeCreationTrait;

  /**
   * File status for a temporary file (core only defines STATUS_PERMANENT).
   */
  private const int TEMPORARY = 0;

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'field',
    'file',
    'image',
    'leap_file_manager',
    'media',
    'system',
    'user',
  ];

  /**
   * The source field of the test media type.
   */
  private string $sourceField;

  /**
   * {@inheritdoc}
   */
  public function register(ContainerBuilder $container): void {
    parent::register($container);
    $container->register('stream_wrapper.private', PrivateStream::class)
      ->addTag('stream_wrapper', ['scheme' => 'private']);
  }

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->setSetting('file_private_path', $this->siteDirectory . '/private');

    $this->installEntitySchema('user');
    $this->installEntitySchema('file');
    $this->installEntitySchema('media');
    $this->installSchema('file', ['file_usage']);
    $this->installConfig(['field', 'system', 'image', 'file', 'media', 'leap_file_manager']);

    $media_type = $this->createMediaType('file', ['id' => 'document']);
    $this->sourceField = $media_type->getSource()->getConfiguration()['source_field'];

    $fields = [
      'field_leap_staged_file' => ['entity_reference', ['target_type' => 'file'], []],
      'field_leap_keep_original' => ['boolean', [], [['value' => 1]]],
      'field_leap_rename_file' => ['string', [], []],
    ];
    foreach ($fields as $name => [$type, $settings, $default]) {
      FieldStorageConfig::create([
        'field_name' => $name,
        'entity_type' => 'media',
        'type' => $type,
        'settings' => $settings,
      ])->save();
      FieldConfig::create([
        'field_name' => $name,
        'entity_type' => 'media',
        'bundle' => 'document',
        'default_value' => $default,
      ])->save();
    }
  }

  /**
   * Provides the two transfer engines.
   *
   * @return array<string, array{bool}>
   *   Data sets keyed by engine name; TRUE selects the native engine.
   */
  public static function engines(): array {
    return [
      'native engine' => [TRUE],
      'manual engine' => [FALSE],
    ];
  }

  /**
   * An unpublished media file moves to secure storage and back when published.
   */
  #[DataProvider('engines')]
  public function testUnpublishedThenPublish(bool $native): void {
    $this->useEngine($native);
    $file = $this->createFile('public://documents/u1.pdf', 'U1');
    $media = $this->createMedia($file, FALSE);
    $this->assertMediaFile($media, $file->id(), $this->secure('documents/u1.pdf'), 'U1');
    $this->assertFileDoesNotExist('public://documents/u1.pdf');

    $this->saveMedia($media, ['status' => TRUE]);
    $this->assertMediaFile($media, $file->id(), 'public://documents/u1.pdf', 'U1');
  }

  /**
   * A replacement stays private while unpublished and goes live when published.
   */
  #[DataProvider('engines')]
  public function testReplacementPrivateWhileUnpublishedLiveWhenPublished(bool $native): void {
    $this->useEngine($native);
    $original = $this->createFile('public://documents/u2.pdf', 'ORIGINAL');
    $media = $this->createMedia($original, TRUE);
    $staged = $this->createFile($this->secure('documents/u2.pdf'), 'REPLACEMENT', self::TEMPORARY);

    $this->saveMedia($media, [
      'field_leap_staged_file' => $staged->id(),
      'field_leap_keep_original' => TRUE,
      'status' => FALSE,
    ]);
    $this->assertMediaFile($media, $staged->id(), $this->secure('documents/u2.pdf'), 'REPLACEMENT');
    $this->assertFileDoesNotExist('public://documents/u2.pdf');

    $this->saveMedia($media, ['status' => TRUE]);
    $this->assertMediaFile($media, $staged->id(), 'public://documents/u2.pdf', 'REPLACEMENT');
  }

  /**
   * Replacing a published media item overwrites the live file in place.
   */
  #[DataProvider('engines')]
  public function testPublishedInPlaceReplacement(bool $native): void {
    $this->useEngine($native);
    $original = $this->createFile('public://documents/u3.pdf', 'ORIGINAL');
    $media = $this->createMedia($original, TRUE);
    $staged = $this->createFile($this->secure('documents/u3.pdf'), 'REPLACEMENT', self::TEMPORARY);

    $this->saveMedia($media, [
      'field_leap_staged_file' => $staged->id(),
      'field_leap_keep_original' => TRUE,
      'status' => TRUE,
    ]);
    $this->assertMediaFile($media, $staged->id(), 'public://documents/u3.pdf', 'REPLACEMENT');
    $this->assertNull($this->fileRecord($original->id()));
  }

  /**
   * A non-default revision keeps a replacement private until published.
   */
  #[DataProvider('engines')]
  public function testNonDefaultRevisionStagesUntilPublished(bool $native): void {
    $this->useEngine($native);
    $original = $this->createFile('public://documents/u4.pdf', 'ORIGINAL');
    $media = $this->createMedia($original, TRUE);
    $staged = $this->createFile($this->secure('documents/u4.pdf'), 'REPLACEMENT', self::TEMPORARY);

    $storage = $this->container->get('entity_type.manager')->getStorage('media');
    $draft = $storage->createRevision($this->reload($media), FALSE);
    $draft->set('field_leap_staged_file', $staged->id());
    $draft->set('field_leap_keep_original', TRUE);
    $draft->setUnpublished();
    $draft->save();

    $this->assertMediaFile($media, $original->id(), 'public://documents/u4.pdf', 'ORIGINAL');
    $this->assertFileExists($this->secure('documents/u4.pdf'));

    $latest = $storage->loadRevision($storage->getLatestRevisionId($media->id()));
    $latest->isDefaultRevision(TRUE);
    $latest->setPublished();
    $latest->save();

    $this->assertMediaFile($media, $staged->id(), 'public://documents/u4.pdf', 'REPLACEMENT');
    $this->assertNull($this->fileRecord($original->id()));
  }

  /**
   * Selects the transfer engine; it is fixed when the manager is built.
   */
  private function useEngine(bool $native): void {
    $this->config('leap_file_manager.settings')->set('use_private_filesystem', $native)->save();
  }

  /**
   * Returns the file manager service.
   */
  private function manager(): MediaFileManager {
    return $this->container->get('leap_file_manager.manager');
  }

  /**
   * Returns a URI in the active engine's secure storage.
   */
  private function secure(string $path): string {
    return $this->manager()->getSecureScheme() . $path;
  }

  /**
   * Creates a file entity on disk.
   */
  private function createFile(string $uri, string $content, int $status = FileInterface::STATUS_PERMANENT): FileInterface {
    $file_system = $this->container->get('file_system');
    $directory = $file_system->dirname($uri);
    $file_system->prepareDirectory($directory, FileSystemInterface::CREATE_DIRECTORY);
    file_put_contents($uri, $content);
    $file = File::create(['uri' => $uri, 'status' => $status]);
    $file->save();
    return $file;
  }

  /**
   * Creates a document media item with the given publication status.
   */
  private function createMedia(FileInterface $file, bool $published): MediaInterface {
    $media = Media::create([
      'bundle' => 'document',
      'name' => $file->getFilename(),
      $this->sourceField => ['target_id' => $file->id()],
      'status' => $published,
    ]);
    $media->save();
    return $media;
  }

  /**
   * Updates the latest revision of a media item and saves it.
   *
   * @param \Drupal\media\MediaInterface $media
   *   The media item.
   * @param array<string, mixed> $values
   *   Field values keyed by field name.
   */
  private function saveMedia(MediaInterface $media, array $values): void {
    $storage = $this->container->get('entity_type.manager')->getStorage('media');
    $latest = $storage->loadRevision($storage->getLatestRevisionId($media->id()));
    foreach ($values as $field => $value) {
      $latest->set($field, $value);
    }
    $latest->save();
  }

  /**
   * Reloads a media item from storage.
   */
  private function reload(MediaInterface $media): MediaInterface {
    $storage = $this->container->get('entity_type.manager')->getStorage('media');
    $storage->resetCache([$media->id()]);
    return $storage->load($media->id());
  }

  /**
   * Loads a file entity from storage, bypassing the static cache.
   */
  private function fileRecord(int|string $fid): ?FileInterface {
    $storage = $this->container->get('entity_type.manager')->getStorage('file');
    $storage->resetCache([$fid]);
    return $storage->load($fid);
  }

  /**
   * Asserts a media item references $fid, stored at $uri with $content.
   */
  private function assertMediaFile(MediaInterface $media, int|string $fid, string $uri, string $content): void {
    $this->assertEquals($fid, $this->reload($media)->get($this->sourceField)->target_id);
    $record = $this->fileRecord($fid);
    $this->assertNotNull($record, "File $fid still exists.");
    $this->assertSame($uri, $record->getFileUri());
    $this->assertSame($content, file_get_contents($uri));
  }

}
