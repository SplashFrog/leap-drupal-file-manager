<?php

declare(strict_types=1);

namespace Drupal\leap_file_manager\Form;

use Drupal\Component\FileSecurity\FileSecurity;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Config\TypedConfigManagerInterface;
use Drupal\Core\File\FileSystemInterface;
use Drupal\Core\Form\ConfigFormBase;
use Drupal\Core\Form\FormStateInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Configure Leap File Manager settings.
 */
final class SettingsForm extends ConfigFormBase {

  /**
   * Constructs a SettingsForm object.
   *
   * @param \Drupal\Core\Config\ConfigFactoryInterface $config_factory
   *   The factory for configuration objects.
   * @param \Drupal\Core\Config\TypedConfigManagerInterface $typed_config_manager
   *   The typed config manager.
   * @param \Drupal\Core\File\FileSystemInterface $fileSystem
   *   The file system service.
   */
  public function __construct(
    ConfigFactoryInterface $config_factory,
    TypedConfigManagerInterface $typed_config_manager,
    protected readonly FileSystemInterface $fileSystem,
  ) {
    parent::__construct($config_factory, $typed_config_manager);
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): self {
    return new self(
      $container->get('config.factory'),
      $container->get('config.typed'),
      $container->get('file_system')
    );
  }

  /**
   * {@inheritdoc}
   */
  protected function getEditableConfigNames(): array {
    return ['leap_file_manager.settings'];
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'leap_file_manager_settings_form';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state): array {
    $config = $this->config('leap_file_manager.settings');

    $form['use_private_filesystem'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Use Private File System'),
      '#default_value' => $config->get('use_private_filesystem'),
      '#description' => $this->t('If enabled, secure files (staged drafts and archived media) will be stored in the <code>private://</code> directory. Ensure this is configured in <code>settings.php</code>.'),
    ];

    $form['public_fallback_path'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Public Fallback Path'),
      '#default_value' => $config->get('public_fallback_path'),
      '#required' => TRUE,
      '#description' => $this->t('The directory name within <code>public://</code> to use if the private file system is disabled or unavailable. Do not use leading or trailing slashes.'),
    ];

    return parent::buildForm($form, $form_state);
  }

  /**
   * {@inheritdoc}
   */
  public function validateForm(array &$form, FormStateInterface $form_state): void {
    parent::validateForm($form, $form_state);
    // Only plain folder names, so the path cannot leave public:// (no "..").
    $path = trim((string) $form_state->getValue('public_fallback_path'), '/ ');
    if (!preg_match('#^[A-Za-z0-9_-]+(/[A-Za-z0-9_-]+)*$#', $path)) {
      $form_state->setErrorByName('public_fallback_path', $this->t('Use only letters, numbers, hyphens and underscores, with "/" between folder names.'));
    }
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $config = $this->config('leap_file_manager.settings');
    $old_path = $config->get('public_fallback_path');
    $new_path = trim((string) $form_state->getValue('public_fallback_path'), '/ ');

    // Handle directory management (renaming or creating fallback folders).
    $this->manageSecureDirectory($old_path, $new_path);

    $config
      ->set('use_private_filesystem', $form_state->getValue('use_private_filesystem'))
      ->set('public_fallback_path', $new_path)
      ->save();

    parent::submitForm($form, $form_state);
  }

  /**
   * Renames or creates the fallback directory and denies web access to it.
   *
   * @param string $old_path
   *   The previous fallback path.
   * @param string $new_path
   *   The new fallback path.
   */
  private function manageSecureDirectory(string $old_path, string $new_path): void {
    // Resolve the absolute physical path of the public directory.
    $public_base_real = $this->fileSystem->realpath('public://');
    if (!$public_base_real) {
      $this->messenger()->addError($this->t('Could not resolve the physical path for public://'));
      return;
    }

    $old_real = $public_base_real . '/' . $old_path;
    $new_real = $public_base_real . '/' . $new_path;

    // 1. If the path changed, move the existing directory to the new name.
    if ($old_path !== $new_path && is_dir($old_real)) {
      if (rename($old_real, $new_real)) {
        $this->messenger()->addStatus($this->t('Secure directory renamed from %old to %new.', [
          '%old' => $old_path,
          '%new' => $new_path,
        ]));
      }
      else {
        $this->messenger()->addError($this->t('Could not rename the secure directory. Check host permissions.'));
      }
    }

    // 2. Create the directory, and deny web access to it (Apache only).
    $directory = 'public://' . $new_path;
    if (!$this->fileSystem->prepareDirectory($directory, FileSystemInterface::CREATE_DIRECTORY | FileSystemInterface::MODIFY_PERMISSIONS)) {
      $this->messenger()->addError($this->t('Could not create the secure directory %path. Check host permissions.', ['%path' => $directory]));
      return;
    }
    if (!FileSecurity::writeHtaccess($directory)) {
      $this->messenger()->addError($this->t('Could not write the .htaccess file in %path.', ['%path' => $directory]));
    }
  }

}
