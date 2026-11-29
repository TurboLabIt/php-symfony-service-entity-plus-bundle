<?php
namespace TurboLabIt\ServiceEntityPlusBundle\Tests;

use ArrayIterator;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\Pagination\Page;
use Doctrine\ORM\Tools\Pagination\Paginator;
use Error;
use PHPUnit\Framework\TestCase;
use Traversable;
use TurboLabIt\ServiceEntityPlusBundle\SEPCollection;


/**
 * A page (OffsetPaginator, CursorPaginator, the legacy Paginator) counts its total with a COUNT query of its own: the
 * collection runs it only when countTotalBeforePagination() is asked, which most loads never do. Self-contained (the
 * fixtures are below), so it runs on its own: `vendor/bin/phpunit tests/TotalBeforePaginationTest.php`
 */
class TotalBeforePaginationTest extends TestCase
{
    public function testAPageIsCountedOnlyWhenItsTotalIsAsked() : void
    {
        $page       = new CountingPage([new TestEntity(1), new TestEntity(2)], 57);
        $collection = $this->buildCollection()->setEntities($page);

        $this->assertSame(0, $page->countQueries, "Loading the page runs no COUNT");
        $this->assertCount(2, $collection);

        $this->assertSame(57, $collection->countTotalBeforePagination());
        $collection->countTotalBeforePagination();
        $this->assertSame(1, $page->countQueries, "The COUNT runs once, however many times the total is asked");
    }


    public function testALegacyPaginatorIsCountedOnlyWhenItsTotalIsAsked() : void
    {
        $countQueries   = 0;
        $paginator      = $this->createStub(Paginator::class);
        $paginator->method('getIterator')->willReturn( new ArrayIterator([new TestEntity(1)]) );
        $paginator->method('count')->willReturnCallback(function() use(&$countQueries) {
            $countQueries++;
            return 42;
        });

        $collection = $this->buildCollection()->setEntities($paginator);
        $this->assertSame(0, $countQueries, "Loading the paginator runs no COUNT");

        $this->assertSame(42, $collection->countTotalBeforePagination());
        $collection->countTotalBeforePagination();
        $this->assertSame(1, $countQueries, "The COUNT runs once, however many times the total is asked");
    }


    public function testAnArrayIsCountedAtOnce() : void
    {
        $collection = $this->buildCollection()->setEntities([new TestEntity(1), new TestEntity(2), new TestEntity(3)]);

        $this->assertSame(3, $collection->readTheTotalDirectly());
        $this->assertSame(3, $collection->countTotalBeforePagination());
    }


    public function testTheNextLoadReplacesATotalNeverAsked() : void
    {
        $page       = new CountingPage([new TestEntity(1), new TestEntity(2)], 57);
        $collection = $this->buildCollection()->setEntities($page)->setEntities([new TestEntity(3)]);

        $this->assertSame(1, $collection->countTotalBeforePagination());
        $this->assertSame(0, $page->countQueries);
    }


    public function testASubclassReadingThePropertyDirectlyNeverGetsAWrongTotal() : void
    {
        $collection = $this->buildCollection()->setEntities( new CountingPage([new TestEntity(1)], 57) );

        try {
            $collection->readTheTotalDirectly();
            $this->fail("Read before countTotalBeforePagination(), the property must be an Error, not a number");

        } catch(Error $ex) {

            $this->assertStringContainsString('must not be accessed before initialization', $ex->getMessage());
        }

        $collection->countTotalBeforePagination();
        $this->assertSame(57, $collection->readTheTotalDirectly());
    }


    public function testASubclassWritingThePropertyKeepsItsTotal() : void
    {
        $page       = new CountingPage([new TestEntity(1)], 57);
        $collection = $this->buildCollection()->setEntities($page)->writeTheTotalDirectly(5);

        $this->assertSame(5, $collection->countTotalBeforePagination());
        $this->assertSame(0, $page->countQueries);
    }


    protected function buildCollection() : TestCollection
    {
        return new TestCollection( $this->createStub(EntityManagerInterface::class) );
    }
}


class TestCollection extends SEPCollection
{
    public function createService(TestEntity $entity) : TestEntity { return $entity; }


    // what a subclass does if it reads the property instead of calling countTotalBeforePagination()
    public function readTheTotalDirectly() : int { return $this->countTotalBeforePagination; }


    public function writeTheTotalDirectly(int $total) : static
    {
        $this->countTotalBeforePagination = $total;
        return $this;
    }
}


class TestEntity
{
    public function __construct(protected int $id) {}

    public function getId() : int { return $this->id; }
}


// what OffsetPaginator returns, counting how many times its COUNT query would run
class CountingPage implements Page
{
    public int $countQueries = 0;


    public function __construct(protected array $items, protected int $totalCount) {}

    #[\Override]
    public function getItems() : array { return $this->items; }

    #[\Override]
    public function getIterator() : Traversable { return new ArrayIterator($this->items); }

    #[\Override]
    public function count() : int { return count($this->items); }

    #[\Override]
    public function getTotalCount() : int
    {
        $this->countQueries++;
        return $this->totalCount;
    }

    #[\Override]
    public function hasPreviousPage() : bool { return false; }

    #[\Override]
    public function hasNextPage() : bool { return true; }

    #[\Override]
    public function hasToPaginate() : bool { return true; }
}
