<?php

declare(strict_types=1);

namespace Drupal\leap_file_manager\Hook;

use Drupal\Component\Utility\Html;
use Drupal\Core\Extension\ModuleExtensionList;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\Url;

/**
 * Help hook implementations for Leap File Manager.
 */
final class HelpHooks {

  use StringTranslationTrait;

  /**
   * Constructs a HelpHooks object.
   *
   * @param \Drupal\Core\Extension\ModuleExtensionList $moduleExtensionList
   *   The module extension list service.
   */
  public function __construct(
    private readonly ModuleExtensionList $moduleExtensionList,
  ) {}

  /**
   * Implements hook_help().
   */
  #[Hook('help')]
  public function help(string $route_name, RouteMatchInterface $route_match): string {
    if ($route_name !== 'help.page.leap_file_manager') {
      return '';
    }

    $module_path = $this->moduleExtensionList->getPath('leap_file_manager');
    $command = 'drush recipe ' . $module_path . '/recipes/leap_file_manager';

    $output = '<h3>' . $this->t('About') . '</h3>';
    $output .= '<p>' . $this->t('Leap File Manager replaces media files in place, so a document keeps its URL when its file changes.') . '</p>';
    $output .= '<h3>' . $this->t('Installation Instructions') . '</h3>';
    $output .= '<p>' . $this->t('To complete the setup and attach the replacement and rename fields to your media types, you must run the following Drush command from your project root:') . '</p>';
    $output .= '<pre><code>' . Html::escape($command) . '</code></pre>';
    $output .= '<h3>' . $this->t('Configuration') . '</h3>';
    $output .= '<p>' . $this->t('You can configure the secure file system and fallback paths on the <a href=":url">File Manager Settings page</a>.', [
      ':url' => Url::fromRoute('leap_file_manager.settings')->toString(),
    ]) . '</p>';

    return $output;
  }

}
