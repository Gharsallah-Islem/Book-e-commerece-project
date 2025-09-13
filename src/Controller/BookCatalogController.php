<?php

namespace App\Controller;

use App\Form\SearchType;
use App\Repository\BookRepository;
use App\Repository\CategoryRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;
use Psr\Log\LoggerInterface;

class BookCatalogController extends AbstractController
{
    #[Route('/catalog', name: 'app_book_catalog', methods: ['GET'])]
    public function index(Request $request, BookRepository $bookRepository, CategoryRepository $categoryRepository, LoggerInterface $logger): Response
    {
        $page = $request->query->getInt('page', 1);
        $limit = 8;

        // Handle both direct query parameters and form submission
        $searchData = $request->query->all('search', []);
        
        $title = $searchData['title'] ?? $request->query->get('title', '');
        $author = $searchData['author'] ?? $request->query->get('author', '');
        $category = $searchData['category'] ?? $request->query->get('category');
        $priceMin = $searchData['price_min'] ?? $request->query->get('price_min', '');
        $priceMax = $searchData['price_max'] ?? $request->query->get('price_max', '');

        // Convert category object to ID if it's an object
        if (is_object($category) && method_exists($category, 'getId')) {
            $category = $category->getId();
        }

        $priceMin = $priceMin !== '' ? (float)$priceMin : null;
        $priceMax = $priceMax !== '' ? (float)$priceMax : null;

        if ($priceMin !== null && $priceMin < 0) {
            $priceMin = null; // Ignore negative prices
        }
        if ($priceMax !== null && $priceMax < 0) {
            $priceMax = null; // Ignore negative prices
        }
        if ($priceMin !== null && $priceMax !== null && $priceMin > $priceMax) {
            // Swap if min > max
            $temp = $priceMin;
            $priceMin = $priceMax;
            $priceMax = $temp;
        }

        $logger->debug('Applied filters', [
            'title' => $title,
            'author' => $author,
            'category' => $category,
            'priceMin' => $priceMin,
            'priceMax' => $priceMax,
            'page' => $page,
        ]);

        // Apply sorting
        $sort = $request->query->get('sort', 'title-asc');

        // Fetch paginated books using the repository's paginated method
        $paginator = $bookRepository->searchBooksPaginated(
            $title,
            $author,
            $category ? (int)$category : null,
            $priceMin,
            $priceMax,
            $page,
            $limit,
            $sort
        );

        $books = iterator_to_array($paginator);
        $totalItems = count($paginator);
        $totalPages = ceil($totalItems / $limit);

        if ($request->isXmlHttpRequest()) {
            return $this->json([
                'books' => array_map(fn($book) => [
                    'id' => $book->getId(),
                    'title' => $book->getTitle(),
                    'author' => $book->getAuthor(),
                    'price' => $book->getPrice(),
                    'image' => $book->getImage(),
                    'description' => $book->getResume() ?? 'A captivating tale awaits.',
                ], $books)
            ]);
        }

        // Create form with current filter values
        $form = $this->createForm(SearchType::class, [
            'title' => $title,
            'author' => $author,
            'category' => $category ? $categoryRepository->find($category) : null,
            'price_min' => $priceMin,
            'price_max' => $priceMax,
        ]);

        return $this->render('book_catalog/index.html.twig', [
            'form' => $form->createView(),
            'books' => $books,
            'currentPage' => $page,
            'totalPages' => $totalPages,
            'current_filters' => [
                'title' => $title,
                'author' => $author,
                'category' => $category,
                'price_min' => $priceMin,
                'price_max' => $priceMax,
                'sort' => $sort,
            ],
        ]);
    }

    #[Route('/book-details/{id}/json', name: 'app_book_details_json', methods: ['GET'])]
    public function getBookDetails(int $id, BookRepository $bookRepository): JsonResponse
    {
        $book = $bookRepository->find($id);

        if (!$book) {
            throw $this->createNotFoundException('Book not found');
        }

        return $this->json([
            'id' => $book->getId(),
            'title' => $book->getTitle(),
            'author' => $book->getAuthor(),
            'price' => $book->getPrice(),
            'image' => $book->getImage(),
            'description' => $book->getResume() ?? 'A captivating tale awaits.',
        ]);
    }
}
