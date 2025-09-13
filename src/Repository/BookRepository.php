<?php

namespace App\Repository;

use App\Entity\Book;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\Tools\Pagination\Paginator;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Book>
 *
 * @method Book|null find($id, $lockMode = null, $lockVersion = null)
 * @method Book|null findOneBy(array $criteria, array $orderBy = null)
 * @method Book[]    findAll()
 * @method Book[]    findBy(array $criteria, array $orderBy = null, $limit = null, $offset = null)
 */
class BookRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Book::class);
    }

    public function save(Book $entity, bool $flush = false): void
    {
        $this->getEntityManager()->persist($entity);
        if ($flush) {
            $this->getEntityManager()->flush();
        }
    }

    public function remove(Book $entity, bool $flush = false): void
    {
        $this->getEntityManager()->remove($entity);
        if ($flush) {
            $this->getEntityManager()->flush();
        }
    }

    /**
     * Fetch a specified number of random books.
     *
     * @param int $limit Number of books to fetch
     * @return Book[] Array of random books
     */
    public function findRandomBooks(int $limit): array
    {
        $conn = $this->getEntityManager()->getConnection();
        // Explicitly alias the column to ensure 'id' key exists
        $sql = 'SELECT id AS id FROM book ORDER BY RAND() LIMIT :limit';
        $stmt = $conn->prepare($sql);
        $stmt->bindValue('limit', $limit, \PDO::PARAM_INT);
        $result = $stmt->executeQuery()->fetchAllAssociative();

        // Extract IDs with a fallback
        $ids = array_column($result, 'id');
        if (empty($ids)) {
            return [];
        }

        // Ensure the IDs are integers
        $ids = array_map('intval', $ids);

        return $this->createQueryBuilder('b')
            ->andWhere('b.id IN (:ids)')
            ->setParameter('ids', $ids)
            ->getQuery()
            ->getResult();
    }

    /**
     * Find books matching a search query.
     *
     * @param string $query Search term
     * @return Book[] Array of matching books
     */
    public function findBySearchQuery(string $query): array
    {
        return $this->createQueryBuilder('b')
            ->where('b.title LIKE :query OR b.author LIKE :query')
            ->setParameter('query', '%' . $query . '%')
            ->orderBy('b.title', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Search books with filters and return a query builder.
     *
     * @param string|null $title
     * @param string|null $author
     * @param int|null $category
     * @param float|null $priceMin
     * @param float|null $priceMax
     * @return \Doctrine\ORM\QueryBuilder
     */
    public function searchBooksQuery(?string $title, ?string $author, ?int $category, ?float $priceMin, ?float $priceMax): \Doctrine\ORM\QueryBuilder
    {
        $queryBuilder = $this->createQueryBuilder('b')
            ->leftJoin('b.category', 'c');

        if ($title && trim($title) !== '') {
            $queryBuilder->andWhere('b.title LIKE :title')
                ->setParameter('title', '%' . trim($title) . '%');
        }
        if ($author && trim($author) !== '') {
            $queryBuilder->andWhere('b.author LIKE :author')
                ->setParameter('author', '%' . trim($author) . '%');
        }
        if ($category !== null) {
            $queryBuilder->andWhere('c.id = :category')
                ->setParameter('category', $category);
        }
        if ($priceMin !== null) {
            $queryBuilder->andWhere('b.price >= :priceMin')
                ->setParameter('priceMin', $priceMin);
        }
        if ($priceMax !== null) {
            $queryBuilder->andWhere('b.price <= :priceMax')
                ->setParameter('priceMax', $priceMax);
        }

        return $queryBuilder;
    }

    /**
     * Search books with filters and return paginated results.
     *
     * @param string|null $title
     * @param string|null $author
     * @param int|null $category
     * @param float|null $priceMin
     * @param float|null $priceMax
     * @param int $page
     * @param int $limit
     * @param string $sort
     * @return Paginator
     */
    public function searchBooksPaginated(?string $title, ?string $author, ?int $category, ?float $priceMin, ?float $priceMax, int $page, int $limit, string $sort): Paginator
    {
        $queryBuilder = $this->searchBooksQuery($title, $author, $category, $priceMin, $priceMax);

        // Apply sorting
        switch ($sort) {
            case 'title-desc':
                $queryBuilder->orderBy('b.title', 'DESC');
                break;
            case 'price-asc':
                $queryBuilder->orderBy('b.price', 'ASC');
                break;
            case 'price-desc':
                $queryBuilder->orderBy('b.price', 'DESC');
                break;
            default:
                $queryBuilder->orderBy('b.title', 'ASC');
        }

        $queryBuilder->setFirstResult(($page - 1) * $limit)
            ->setMaxResults($limit);

        return new Paginator($queryBuilder->getQuery(), true);
    }

    /**
     * Search books with filters and return results.
     *
     * @param string|null $title
     * @param string|null $author
     * @param int|null $category
     * @param float|null $priceMin
     * @param float|null $priceMax
     * @return Book[]
     */
    public function searchBooks(?string $title, ?string $author, ?int $category, ?float $priceMin, ?float $priceMax): array
    {
        return $this->searchBooksQuery($title, $author, $category, $priceMin, $priceMax)
            ->getQuery()
            ->getResult();
    }
}
