<?php

declare(strict_types=1);

namespace Drupal\leap_file_manager\Hook;

use Drupal\Core\Extension\Requirement\RequirementSeverity;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\Url;
use Drupal\leap_file_manager\MediaFileManager;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Status report entries for Leap File Manager.
 */
final class RequirementsHooks {

  use StringTranslationTrait;

  public function __construct(
    #[Autowire(service: 'leap_file_manager.manager')]
    private readonly MediaFileManager $manager,
  ) {}

  /**
   * Implements hook_runtime_requirements().
   *
   * Warns while unpublished files live in the public fallback directory,
   * which only Apache blocks.
   */
  #[Hook('runtime_requirements')]
  public function runtimeRequirements(): array {
    $scheme = $this->manager->getSecureScheme();
    if ($scheme === 'private://') {
      return [];
    }

    return [
      'leap_file_manager_fallback' => [
        'title' => $this->t('Leap File Manager storage'),
        'value' => $this->t('Public fallback directory (%dir)', ['%dir' => $scheme]),
        'description' => $this->t('Unpublished and archived media files are stored in a public directory. Apache blocks it with an .htaccess file, but other web servers (such as nginx) serve these files to anyone who has the URL. <a href=":url">Use the private file system</a> to keep them private.', [
          ':url' => Url::fromRoute('leap_file_manager.settings')->toString(),
        ]),
        'severity' => RequirementSeverity::Warning,
      ],
    ];
  }

}
