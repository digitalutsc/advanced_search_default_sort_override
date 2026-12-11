<?php

namespace Drupal\Tests\advanced_search_default_sort_override\Functional;

use Drupal\Tests\BrowserTestBase;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the "Default sort only" option in Views UI and on a view page.
 *
 * @group advanced_search_default_sort_override
 */
#[RunTestsInSeparateProcesses]
class DefaultSortOverrideUiTest extends BrowserTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'node',
    'views',
    'views_ui',
    'help',
    'advanced_search_default_sort_override',
    'advanced_search_default_sort_override_test',
  ];

  /**
   * {@inheritdoc}
   */
  protected $defaultTheme = 'stark';

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->drupalCreateContentType(['type' => 'item']);
    $this->drupalCreateNode(['type' => 'item', 'title' => 'Alpha', 'created' => 300]);
    $this->drupalCreateNode(['type' => 'item', 'title' => 'Charlie', 'created' => 100]);
    $this->drupalCreateNode(['type' => 'item', 'title' => 'Bravo', 'created' => 200]);
  }

  /**
   * The view page drops the default sort while a search is active.
   */
  public function testViewPage(): void {
    $search = [
      'a' => [
        ['f' => 'all', 'i' => 'IS', 'v' => 'scarborough'],
      ],
    ];

    // Sorted by nid DESC.
    $this->assertSame(['Bravo', 'Charlie', 'Alpha'], $this->getTitles('test-default-sort-override'));
    // Sorted by the exposed sort "created", then title.
    $this->assertSame(['Charlie', 'Bravo', 'Alpha'], $this->getTitles('test-default-sort-override', $search));
    // The sort chosen in the URL decides, with or without a search.
    $sort = ['sort_by' => 'created', 'sort_order' => 'DESC'];
    $this->assertSame(['Alpha', 'Bravo', 'Charlie'], $this->getTitles('test-default-sort-override', $sort));
    $this->assertSame(['Alpha', 'Bravo', 'Charlie'], $this->getTitles('test-default-sort-override', $search + $sort));

    // A view without the option keeps its default sort.
    $this->assertSame(['Bravo', 'Charlie', 'Alpha'], $this->getTitles('test-default-sort-plain', $search));
    $this->assertSame(['Bravo', 'Charlie', 'Alpha'], $this->getTitles('test-default-sort-plain', $search + $sort));
  }

  /**
   * The sort handler form stores the "Default sort only" option.
   */
  public function testSortHandlerForm(): void {
    $this->drupalLogin($this->drupalCreateUser(['administer views']));
    $base = 'admin/structure/views/nojs/handler/test_default_sort_plain/default/sort/';

    // The option starts unchecked and is saved when checked.
    $this->drupalGet($base . 'title');
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->fieldExists('options[default_sort_only]');
    $this->assertSession()->checkboxNotChecked('options[default_sort_only]');
    $this->assertSession()->pageTextContains('When checked, this sort will only be used as the default sort order: it is removed when a user performs a search, and applied after a sort the user chooses.');
    $this->submitForm(['options[default_sort_only]' => TRUE], 'Apply');
    $this->drupalGet('admin/structure/views/view/test_default_sort_plain');
    $this->submitForm([], 'Save');
    $this->assertSame(TRUE, $this->getSortOption('test_default_sort_plain', 'title'));
    // The other sorts are untouched.
    $this->assertNull($this->getSortOption('test_default_sort_plain', 'nid'));

    // The form shows the saved value, and unchecking it saves FALSE.
    $this->drupalGet($base . 'title');
    $this->assertSession()->checkboxChecked('options[default_sort_only]');
    $this->submitForm(['options[default_sort_only]' => FALSE], 'Apply');
    $this->drupalGet('admin/structure/views/view/test_default_sort_plain');
    $this->submitForm([], 'Save');
    $this->assertSame(FALSE, $this->getSortOption('test_default_sort_plain', 'title'));

    // A flag stored in the view's config shows as checked.
    $this->drupalGet('admin/structure/views/nojs/handler/test_default_sort_override/default/sort/nid');
    $this->assertSession()->checkboxChecked('options[default_sort_only]');

    // Other handler types don't get the option.
    $this->drupalGet('admin/structure/views/nojs/handler/test_default_sort_override/default/filter/status');
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->fieldNotExists('options[default_sort_only]');
    $this->drupalGet('admin/structure/views/nojs/handler/test_default_sort_override/default/field/title');
    $this->assertSession()->fieldNotExists('options[default_sort_only]');
  }

  /**
   * The module's help page.
   */
  public function testHelpPage(): void {
    $this->drupalLogin($this->drupalCreateUser(['access help pages']));
    $this->drupalGet('admin/help/advanced_search_default_sort_override');
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->pageTextContains('About');
  }

  /**
   * Returns the titles a view page lists, in order.
   *
   * @param string $path
   *   The view page path.
   * @param array $query
   *   The query string parameters.
   *
   * @return string[]
   *   The titles.
   */
  protected function getTitles(string $path, array $query = []): array {
    $this->drupalGet($path, ['query' => $query]);
    $this->assertSession()->statusCodeEquals(200);
    $titles = [];
    foreach ($this->getSession()->getPage()->findAll('css', '.views-field-title .field-content') as $element) {
      $titles[] = $element->getText();
    }
    return $titles;
  }

  /**
   * Returns the saved default_sort_only option of a sort handler.
   *
   * @param string $view_id
   *   The view ID.
   * @param string $sort_id
   *   The sort handler ID.
   *
   * @return bool|null
   *   The stored value, NULL when the key is absent.
   */
  protected function getSortOption(string $view_id, string $sort_id): ?bool {
    $this->container->get('config.factory')->reset("views.view.$view_id");
    $sorts = $this->config("views.view.$view_id")->get('display.default.display_options.sorts');
    return $sorts[$sort_id]['default_sort_only'] ?? NULL;
  }

}
