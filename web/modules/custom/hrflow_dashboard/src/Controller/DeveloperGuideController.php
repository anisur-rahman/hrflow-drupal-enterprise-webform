<?php

declare(strict_types=1);

namespace Drupal\hrflow_dashboard\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\DependencyInjection\AutowireTrait;
use League\CommonMark\Environment\Environment;
use League\CommonMark\Extension\CommonMark\CommonMarkCoreExtension;
use League\CommonMark\Extension\HeadingPermalink\HeadingPermalinkExtension;
use League\CommonMark\Extension\Table\TableExtension;
use League\CommonMark\MarkdownConverter;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Shows docs/DEVELOPER_GUIDE.md from the repository as a site page.
 *
 * The Markdown file stays the single source of truth for GitHub and the
 * site. Raw HTML in the file is escaped and unsafe links are dropped.
 */
final class DeveloperGuideController extends ControllerBase {

  use AutowireTrait;

  public const REPOSITORY = 'https://github.com/anisur-rahman/hrflow-drupal-enterprise-webform';

  public function __construct(
    #[Autowire(param: 'app.root')]
    private readonly string $appRoot,
  ) {}

  /**
   * Renders the guide.
   */
  public function page(): array {
    $path = $this->appRoot . '/../docs/DEVELOPER_GUIDE.md';
    if (!is_readable($path)) {
      // Production builds may ship without the docs folder.
      throw new NotFoundHttpException();
    }
    $markdown = (string) file_get_contents($path);
    // The page title already shows the document title.
    $markdown = preg_replace('/\A# .+\R+/', '', $markdown);

    return [
      '#type' => 'container',
      '#attributes' => ['class' => ['usa-prose', 'hrflow-guide']],
      'source' => [
        '#markup' => '<p class="usa-hint">' . $this->t('This page shows <code>docs/DEVELOPER_GUIDE.md</code> from the repository. <a href=":url">View it on GitHub</a>.', [':url' => self::REPOSITORY . '/blob/main/docs/DEVELOPER_GUIDE.md']) . '</p>',
      ],
      'guide' => ['#markup' => $this->toHtml($markdown)],
      '#cache' => ['max-age' => 3600],
    ];
  }

  /**
   * Converts Markdown to HTML suitable for the USWDS theme.
   */
  public function toHtml(string $markdown): string {
    $environment = new Environment([
      'html_input' => 'escape',
      'allow_unsafe_links' => FALSE,
      'heading_permalink' => [
        'id_prefix' => '',
        'fragment_prefix' => '',
        'insert' => 'none',
        'apply_id_to_heading' => TRUE,
      ],
    ]);
    $environment->addExtension(new CommonMarkCoreExtension());
    $environment->addExtension(new TableExtension());
    $environment->addExtension(new HeadingPermalinkExtension());
    $html = (string) (new MarkdownConverter($environment))->convert($markdown);

    // Links to sibling documents (ARCHITECTURE.md, …) point to GitHub.
    $html = preg_replace_callback('/href="([A-Z_]+\.md)(#[^"]*)?"/', static fn(array $m) => 'href="' . self::REPOSITORY . '/blob/main/docs/' . $m[1] . ($m[2] ?? '') . '"', $html);
    // Wide tables and code scroll inside a keyboard-focusable region so the
    // page still reflows at 320 CSS pixels (WCAG 1.4.10, 2.1.1).
    $label = htmlspecialchars((string) $this->t('Table (scrolls horizontally)'), ENT_QUOTES);
    $html = str_replace('<table>', sprintf('<div class="hrflow-scroll" role="region" aria-label="%s" tabindex="0"><table class="usa-table usa-table--borderless usa-table--compact">', $label), $html);
    $html = str_replace('</table>', '</table></div>', $html);
    return str_replace('<pre>', '<pre tabindex="0">', $html);
  }

}
