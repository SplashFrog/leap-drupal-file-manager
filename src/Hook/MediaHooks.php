<?php

declare(strict_types=1);

namespace Drupal\leap_file_manager\Hook;

use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\leap_file_manager\Form\MediaFormHandler;
use Drupal\leap_file_manager\MediaFileManager;
use Drupal\media\MediaInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Entity and form hook implementations for Leap File Manager.
 */
final class MediaHooks {

  /**
   * Constructs a MediaHooks object.
   *
   * @param \Drupal\leap_file_manager\MediaFileManager $manager
   *   The file manager orchestrator.
   * @param \Drupal\leap_file_manager\Form\MediaFormHandler $formHandler
   *   The media form handler.
   */
  public function __construct(
    #[Autowire(service: 'leap_file_manager.manager')]
    private readonly MediaFileManager $manager,
    #[Autowire(service: 'leap_file_manager.form_handler')]
    private readonly MediaFormHandler $formHandler,
  ) {}

  /**
   * Implements hook_form_BASE_FORM_ID_alter() for media forms.
   */
  #[Hook('form_media_form_alter')]
  public function formMediaFormAlter(array &$form, FormStateInterface $form_state, string $form_id): void {
    // Drupal media form IDs typically look like:
    // - media_document_add_form
    // - media_document_edit_form.
    if (preg_match('/^media_.*_form$/', $form_id)) {
      $this->formHandler->alterForm($form, $form_state);
    }
  }

  /**
   * Implements hook_ENTITY_TYPE_presave() for media entities.
   */
  #[Hook('media_presave')]
  public function mediaPresave(EntityInterface $entity): void {
    if ($entity instanceof MediaInterface) {
      $this->manager->processPresave($entity);
    }
  }

  /**
   * Implements hook_ENTITY_TYPE_update() for media entities.
   */
  #[Hook('media_update')]
  public function mediaUpdate(EntityInterface $entity): void {
    if ($entity instanceof MediaInterface) {
      $this->manager->processUpdate($entity);
    }
  }

}
