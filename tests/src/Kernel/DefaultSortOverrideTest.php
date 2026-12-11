<?php

namespace Drupal\Tests\advanced_search_default_sort_override\Kernel;

use Drupal\Core\Routing\RouteObjectInterface;
use Drupal\KernelTests\KernelTestBase;
use Drupal\Tests\node\Traits\ContentTypeCreationTrait;
use Drupal\Tests\node\Traits\NodeCreationTrait;
use Drupal\views\ViewExecutable;
use Drupal\views\Views;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Route;

/**
 * Tests "default sort only" sorts with a search and with a chosen sort.
 *
 * Test_default_sort_override sorts by nid DESC (default sort only), then by
 * the exposed sort "created" and by title (both kept). Test_default_sort_plain
 * is the same view without the flag.
 *
 * @group advanced_search_default_sort_override
 */
#[RunTestsInSeparateProcesses]
class DefaultSortOverrideTest extends KernelTestBase {

  use ContentTypeCreationTrait;
  use NodeCreationTrait;

  /**
   * The query string of an advanced search, as on the ecn site.
   */
  const SEARCH = [
    'a' => [
      ['f' => 'all', 'i' => 'IS', 'v' => 'scarborough'],
    ],
  ];

  /**
   * Node IDs ordered by nid DESC, the default sort.
   */
  const DEFAULT_ORDER = [3, 2, 1];

  /**
   * Node IDs ordered by created ASC, then title ASC.
   */
  const CREATED_ORDER = [2, 3, 1];

  /**
   * Node IDs ordered by created DESC.
   */
  const CREATED_DESC_ORDER = [1, 3, 2];

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system',
    'user',
    'field',
    'text',
    'filter',
    'node',
    'views',
    'advanced_search_default_sort_override',
    'advanced_search_default_sort_override_test',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->installEntitySchema('user');
    $this->installEntitySchema('node');
    $this->installSchema('node', ['node_access']);
    $this->installConfig([
      'system',
      'field',
      'filter',
      'node',
      'views',
      'advanced_search_default_sort_override_test',
    ]);
    $this->createContentType(['type' => 'item']);

    // Each sort gives a different order.
    $this->createNode(['type' => 'item', 'title' => 'Alpha', 'created' => 300]);
    $this->createNode(['type' => 'item', 'title' => 'Charlie', 'created' => 100]);
    $this->createNode(['type' => 'item', 'title' => 'Bravo', 'created' => 200]);
  }

  /**
   * Without a search the default sort applies.
   */
  public function testNoSearch(): void {
    $view = $this->runView('test_default_sort_override', []);
    $this->assertSame(self::DEFAULT_ORDER, $this->resultIds($view));
    $this->assertSame(['nid', 'created', 'title'], array_keys($view->sort));

    // Other query parameters are not a search.
    $view = $this->runView('test_default_sort_override', ['page' => '0', 'search_api_fulltext' => 'x']);
    $this->assertSame(self::DEFAULT_ORDER, $this->resultIds($view));
  }

  /**
   * A search removes the "default sort only" sort and keeps the others.
   */
  public function testSearch(): void {
    $view = $this->runView('test_default_sort_override', self::SEARCH);
    $this->assertSame(self::CREATED_ORDER, $this->resultIds($view));
    $this->assertSame(['created', 'title'], array_keys($view->sort));
    $this->assertStringNotContainsString('nid DESC', (string) $view->build_info['query']);

    // An empty "a" parameter counts as a search too.
    $view = $this->runView('test_default_sort_override', ['a' => '']);
    $this->assertSame(self::CREATED_ORDER, $this->resultIds($view));
  }

  /**
   * An exposed sort chosen in the URL decides the order.
   */
  public function testExplicitSort(): void {
    $sort = ['sort_by' => 'created', 'sort_order' => 'DESC'];

    // Without a search the default sort moves behind the other sorts. On fjt
    // (/repertoire) it stayed first, and the chosen sort did nothing.
    $view = $this->runView('test_default_sort_override', $sort);
    $this->assertSame(self::CREATED_DESC_ORDER, $this->resultIds($view));
    $this->assertSame(['created', 'title', 'nid'], array_keys($view->sort));

    $view = $this->runView('test_default_sort_override', ['sort_by' => 'created', 'sort_order' => 'ASC']);
    $this->assertSame(self::CREATED_ORDER, $this->resultIds($view));

    // With a search the default sort is removed, as without a chosen sort.
    $view = $this->runView('test_default_sort_override', self::SEARCH + $sort);
    $this->assertSame(self::CREATED_DESC_ORDER, $this->resultIds($view));
    $this->assertSame(['created', 'title'], array_keys($view->sort));

    $view = $this->runView('test_default_sort_override', self::SEARCH + ['sort_by' => 'created', 'sort_order' => 'ASC']);
    $this->assertSame(self::CREATED_ORDER, $this->resultIds($view));
  }

  /**
   * A sort_by that is not an exposed sort of the view leaves the sorts alone.
   *
   * Views rejects such a value and shows no results. In a test of its own,
   * because the form error it sets is static and outlives the view.
   */
  public function testUnknownSort(): void {
    foreach (['title', 'nid', 'nope'] as $sort_by) {
      $view = $this->runView('test_default_sort_override', ['sort_by' => $sort_by, 'sort_order' => 'DESC']);
      $this->assertSame(['nid', 'created', 'title'], array_keys($view->sort));
    }
  }

  /**
   * A view without "default sort only" sorts keeps all of them.
   */
  public function testOtherView(): void {
    foreach ([[], self::SEARCH, self::SEARCH + ['sort_by' => 'created', 'sort_order' => 'DESC']] as $query) {
      $view = $this->runView('test_default_sort_plain', $query);
      $this->assertSame(self::DEFAULT_ORDER, $this->resultIds($view));
      $this->assertSame(['nid', 'created', 'title'], array_keys($view->sort));
    }
  }

  /**
   * Views on admin routes (the Views UI preview) keep the default sort.
   */
  public function testAdminRoute(): void {
    $view = $this->runView('test_default_sort_override', self::SEARCH, TRUE);
    $this->assertSame(self::DEFAULT_ORDER, $this->resultIds($view));
    $this->assertSame(['nid', 'created', 'title'], array_keys($view->sort));
  }

  /**
   * A view executed without preExecute() doesn't raise a warning.
   *
   * Advanced Search's pager block calls $view->execute() directly, so
   * hook_views_pre_build() runs before the sort handlers exist. On ecn this
   * logged "foreach() argument must be of type array|object, null given" on
   * every search.
   */
  public function testExecuteWithoutPreExecute(): void {
    foreach (['test_default_sort_override', 'test_default_sort_plain'] as $view_id) {
      $view = $this->runView($view_id, self::SEARCH, FALSE, FALSE);
      // The handlers weren't there to remove, so the default sort applies,
      // as before.
      $this->assertSame(self::DEFAULT_ORDER, $this->resultIds($view));
    }
  }

  /**
   * Runs a view's page display for a request with the given query.
   *
   * @param string $view_id
   *   The view ID.
   * @param array $query
   *   The query string parameters.
   * @param bool $admin
   *   Whether the request is on an admin route.
   * @param bool $pre_execute
   *   Whether to run preExecute() first, as executeDisplay() and preview()
   *   do; FALSE calls execute() alone, as Advanced Search's pager block does.
   *
   * @return \Drupal\views\ViewExecutable
   *   The executed view.
   */
  protected function runView(string $view_id, array $query, bool $admin = FALSE, bool $pre_execute = TRUE): ViewExecutable {
    $request = Request::create('/test-default-sort', 'GET', $query);
    $route = new Route('/test-default-sort', [], [], $admin ? ['_admin_route' => TRUE] : []);
    $request->attributes->set(RouteObjectInterface::ROUTE_OBJECT, $route);
    $request->attributes->set(RouteObjectInterface::ROUTE_NAME, 'test.default_sort');
    $request->setSession($this->container->get('session'));
    $this->container->get('request_stack')->push($request);

    $view = Views::getView($view_id);
    $view->setRequest($request);
    $view->setDisplay('page_1');

    $errors = [];
    set_error_handler(function ($severity, $message, $file, $line) use (&$errors) {
      $errors[] = "$message in $file:$line";
      return TRUE;
    }, E_WARNING | E_NOTICE | E_USER_WARNING | E_USER_NOTICE);
    try {
      if ($pre_execute) {
        $view->preExecute();
      }
      $view->execute();
    }
    finally {
      restore_error_handler();
      $this->container->get('request_stack')->pop();
    }
    $this->assertSame([], $errors, 'No PHP warnings while running the view.');
    return $view;
  }

  /**
   * Returns the node IDs of a view result in order.
   *
   * @param \Drupal\views\ViewExecutable $view
   *   The executed view.
   *
   * @return int[]
   *   The node IDs.
   */
  protected function resultIds(ViewExecutable $view): array {
    return array_map(fn($row) => (int) $row->_entity->id(), $view->result);
  }

}
