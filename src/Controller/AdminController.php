<?php

namespace App\Controller;

use App\Entity\Book;
use App\Entity\Category;
use App\Entity\Order;
use App\Entity\User;
use App\Form\BookType;
use App\Form\CategoryType;
use App\Repository\BookRepository;
use App\Repository\CategoryRepository;
use App\Repository\OrderRepository;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\RequestException;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\String\Slugger\SluggerInterface;
use Symfony\Component\Routing\Annotation\Route;

class AdminController extends AbstractController
{
    private $slugger;
    private $logger;

    public function __construct(SluggerInterface $slugger, LoggerInterface $logger)
    {
        $this->slugger = $slugger;
        $this->logger = $logger;
    }

    #[Route('/admin', name: 'admin_dashboard', methods: ['GET'])]
    public function dashboard(Request $request, OrderRepository $orderRepository, BookRepository $bookRepository, UserRepository $userRepository): Response
    {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');

        // Get date range from query parameters (default to last 30 days)
        $startDateStr = $request->query->get('start_date', (new \DateTime())->modify('-30 days')->format('Y-m-d'));
        $endDateStr = $request->query->get('end_date', (new \DateTime())->format('Y-m-d'));

        try {
            $startDate = new \DateTime($startDateStr);
            $endDate = new \DateTime($endDateStr);
            $endDate->setTime(23, 59, 59); // Include the whole end date
        } catch (\Exception $e) {
            $startDate = (new \DateTime())->modify('-30 days');
            $endDate = new \DateTime();
            $endDate->setTime(23, 59, 59);
        }

        // Fetch orders within the date range
        $orders = $orderRepository->createQueryBuilder('o')
            ->where('o.createdAt >= :startDate')
            ->andWhere('o.createdAt <= :endDate')
            ->setParameter('startDate', $startDate)
            ->setParameter('endDate', $endDate)
            ->getQuery()
            ->getResult();

        // Metrics
        $totalRevenue = array_sum(array_map(fn($order) => $order->getTotal(), $orders));
        $totalOrders = count($orders);
        $pendingOrders = count(array_filter($orders, fn($order) => $order->getStatus() === 'pending'));
        $averageOrderValue = $totalOrders > 0 ? $totalRevenue / $totalOrders : 0;
        $profit = $totalRevenue * 0.85; // Assuming 80% profit margin (adjust as needed)

        // Most Sold Books
        $bookSales = [];
        foreach ($orders as $order) {
            foreach ($order->getOrderItems() as $item) {
                $bookTitle = $item->getBook()->getTitle();
                $quantity = $item->getQuantity();
                if (!isset($bookSales[$bookTitle])) {
                    $bookSales[$bookTitle] = 0;
                }
                $bookSales[$bookTitle] += $quantity;
            }
        }
        arsort($bookSales);
        $topBooks = array_slice($bookSales, 0, 5); // Top 5 books

        // Purchases Over Time (by month)
        $purchasesByMonth = [];
        $currentDate = clone $startDate;
        while ($currentDate <= $endDate) {
            $monthKey = $currentDate->format('Y-m');
            $purchasesByMonth[$monthKey] = 0;
            $currentDate->modify('+1 month');
        }
        foreach ($orders as $order) {
            $monthKey = $order->getCreatedAt()->format('Y-m');
            if (isset($purchasesByMonth[$monthKey])) {
                $purchasesByMonth[$monthKey]++;
            }
        }

        // Revenue Over Time (by month)
        $revenueByMonth = [];
        $currentDate = clone $startDate;
        while ($currentDate <= $endDate) {
            $monthKey = $currentDate->format('Y-m');
            $revenueByMonth[$monthKey] = 0;
            $currentDate->modify('+1 month');
        }
        foreach ($orders as $order) {
            $monthKey = $order->getCreatedAt()->format('Y-m');
            if (isset($revenueByMonth[$monthKey])) {
                $revenueByMonth[$monthKey] += $order->getTotal();
            }
        }

        // Top Customers by Purchase Value
        $customerPurchases = [];
        foreach ($orders as $order) {
            $userId = $order->getUser()->getId();
            $userEmail = $order->getUser()->getEmail();
            if (!isset($customerPurchases[$userId])) {
                $customerPurchases[$userId] = ['email' => $userEmail, 'total' => 0];
            }
            $customerPurchases[$userId]['total'] += $order->getTotal();
        }
        usort($customerPurchases, fn($a, $b) => $b['total'] <=> $a['total']);
        $topCustomers = array_slice($customerPurchases, 0, 5);

        return $this->render('admin_dashboard.html.twig', [
            'totalRevenue' => $totalRevenue,
            'profit' => $profit,
            'pendingOrders' => $pendingOrders,
            'averageOrderValue' => $averageOrderValue,
            'topBooks' => $topBooks,
            'purchasesByMonth' => $purchasesByMonth,
            'revenueByMonth' => $revenueByMonth,
            'topCustomers' => $topCustomers,
            'startDate' => $startDate->format('Y-m-d'),
            'endDate' => $endDate->format('Y-m-d'),
        ]);
    }

    #[Route('/admin/books', name: 'admin_books', methods: ['GET'])]
    public function books(BookRepository $bookRepository): Response
    {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');
        $books = $bookRepository->findAll();
        $totalBooks = count($books);
        $averagePrice = $totalBooks > 0 ? array_sum(array_map(fn($book) => $book->getPrice(), $books)) / $totalBooks : 0;

        return $this->render('admin/book/index.html.twig', [
            'books' => $books,
            'totalBooks' => $totalBooks,
            'averagePrice' => number_format($averagePrice, 2),
        ]);
    }

    #[Route('/admin/books/new', name: 'admin_books_create', methods: ['GET', 'POST'])]
    public function createBook(Request $request, BookRepository $bookRepository): Response
    {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');
        $book = new Book();
        $form = $this->createForm(BookType::class, $book);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            // Validate book title
            $title = $book->getTitle();

            // Check length (must be under 21 characters)
            if (strlen($title) > 20) {
                $this->addFlash('error', 'Book title must be 20 characters or less.');
                return $this->render('admin/book/new.html.twig', [
                    'book' => $book,
                    'form' => $form->createView(),
                ]);
            }

            // Check for valid characters (letters, numbers, spaces, and basic punctuation)
            if (!preg_match('/^[A-Za-z0-9\s,.\'-]+$/', $title)) {
                $this->addFlash('error', 'Book title can only contain letters, numbers, spaces, commas, periods, hyphens, and apostrophes.');
                return $this->render('admin/book/new.html.twig', [
                    'book' => $book,
                    'form' => $form->createView(),
                ]);
            }

            // Generate slug using the title
            $book->setSlug(strtolower(preg_replace('/[^A-Za-z0-9-]+/', '-', $title)));
            $bookRepository->save($book, true);

            $this->addFlash('success', 'Book created successfully!');
            return $this->redirectToRoute('admin_books');
        }

        return $this->render('admin/book/new.html.twig', [
            'book' => $book,
            'form' => $form->createView(),
        ]);
    }

    #[Route('/admin/books/{id}', name: 'admin_books_show', methods: ['GET'], requirements: ['id' => '\d+'])]
    public function showBook(Book $book): Response
    {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');
        return $this->render('admin/book/show.html.twig', [
            'book' => $book,
        ]);
    }

    #[Route('/admin/books/{id}/edit', name: 'admin_books_edit', methods: ['GET', 'POST'], requirements: ['id' => '\d+'])]
    public function editBook(Request $request, Book $book, BookRepository $bookRepository): Response
    {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');
        $form = $this->createForm(BookType::class, $book);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            // Validate book title
            $title = $book->getTitle();

            // Check length (must be under 21 characters)
            if (strlen($title) > 20) {
                $this->addFlash('error', 'Book title must be 20 characters or less.');
                return $this->render('admin/book/edit.html.twig', [
                    'book' => $book,
                    'form' => $form->createView(),
                ]);
            }

            // Check for valid characters (letters, numbers, spaces, and basic punctuation)
            if (!preg_match('/^[A-Za-z0-9\s,.\'-]+$/', $title)) {
                $this->addFlash('error', 'Book title can only contain letters, numbers, spaces, commas, periods, hyphens, and apostrophes.');
                return $this->render('admin/book/edit.html.twig', [
                    'book' => $book,
                    'form' => $form->createView(),
                ]);
            }

            // Generate slug using the title
            $book->setSlug(strtolower(preg_replace('/[^A-Za-z0-9-]+/', '-', $title)));
            $bookRepository->save($book, true);

            $this->addFlash('success', 'Book updated successfully!');
            return $this->redirectToRoute('admin_books');
        }

        return $this->render('admin/book/edit.html.twig', [
            'book' => $book,
            'form' => $form->createView(),
        ]);
    }

    #[Route('/admin/books/{id}/delete', name: 'admin_books_delete', methods: ['POST'], requirements: ['id' => '\d+'])]
    public function deleteBook(Request $request, Book $book, BookRepository $bookRepository): Response
    {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');
        if ($this->isCsrfTokenValid('delete' . $book->getId(), $request->request->get('_token'))) {
            $bookRepository->remove($book, true);
            $this->addFlash('success', 'Book deleted successfully!');
        }

        return $this->redirectToRoute('admin_books');
    }

    #[Route('/admin/categories', name: 'admin_categories', methods: ['GET'])]
    public function categories(CategoryRepository $categoryRepository): Response
    {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');
        $categories = $categoryRepository->findAll();
        $totalCategories = count($categories);
        $categoriesWithBookCount = array_map(function ($category) {
            return [
                'category' => $category,
                'bookCount' => count($category->getBooks()),
            ];
        }, $categories);

        return $this->render('admin/category/index.html.twig', [
            'categories' => $categoriesWithBookCount,
            'totalCategories' => $totalCategories,
        ]);
    }

    #[Route('/admin/categories/new', name: 'admin_categories_create', methods: ['GET', 'POST'])]
    public function createCategory(Request $request, CategoryRepository $categoryRepository): Response
    {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');
        $category = new Category();
        $form = $this->createForm(CategoryType::class, $category);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $category->computeSlug($this->slugger);
            $categoryRepository->add($category, true);

            $this->addFlash('success', 'Category created successfully!');
            return $this->redirectToRoute('admin_categories');
        }

        return $this->render('admin/category/new.html.twig', [
            'category' => $category,
            'form' => $form->createView(),
        ]);
    }

    #[Route('/admin/categories/{id}', name: 'admin_categories_show', methods: ['GET'], requirements: ['id' => '\d+'])]
    public function showCategory(Category $category): Response
    {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');
        if (!$category) {
            throw $this->createNotFoundException('Category not found');
        }
        return $this->render('admin/category/show.html.twig', [
            'category' => $category,
        ]);
    }

    #[Route('/admin/categories/{id}/edit', name: 'admin_categories_edit', methods: ['GET', 'POST'], requirements: ['id' => '\d+'])]
    public function editCategory(Request $request, Category $category, CategoryRepository $categoryRepository): Response
    {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');
        if (!$category) {
            throw $this->createNotFoundException('Category not found');
        }
        $form = $this->createForm(CategoryType::class, $category);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $category->computeSlug($this->slugger);
            $categoryRepository->add($category, true);

            $this->addFlash('success', 'Category updated successfully!');
            return $this->redirectToRoute('admin_categories');
        }

        return $this->render('admin/category/edit.html.twig', [
            'category' => $category,
            'form' => $form->createView(),
        ]);
    }

    #[Route('/admin/categories/{id}/delete', name: 'admin_categories_delete', methods: ['POST'], requirements: ['id' => '\d+'])]
    public function deleteCategory(Request $request, Category $category, CategoryRepository $categoryRepository): Response
    {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');
        if (!$category) {
            throw $this->createNotFoundException('Category not found');
        }
        if ($this->isCsrfTokenValid('delete' . $category->getId(), $request->request->get('_token'))) {
            $categoryRepository->remove($category, true);
            $this->addFlash('success', 'Category deleted successfully!');
        }

        return $this->redirectToRoute('admin_categories');
    }

    #[Route('/admin/purchases', name: 'admin_purchases', methods: ['GET'])]
    public function purchases(Request $request, OrderRepository $orderRepository): Response
    {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');
        $search = $request->query->get('search', '');
        $statusFilter = $request->query->get('status', '');

        $queryBuilder = $orderRepository->createQueryBuilder('o');
        if ($search) {
            $queryBuilder
                ->andWhere('o.user LIKE :search OR o.id = :searchId')
                ->setParameter('search', '%' . $search . '%')
                ->setParameter('searchId', $search);
        }
        if ($statusFilter) {
            $queryBuilder->andWhere('o.status = :status')->setParameter('status', $statusFilter);
        }
        $orders = $queryBuilder->getQuery()->getResult();

        $totalOrders = count($orders);
        $totalRevenue = array_sum(array_map(fn($order) => $order->getTotal(), $orders));

        return $this->render('admin/purchases/index.html.twig', [
            'orders' => $orders,
            'totalOrders' => $totalOrders,
            'totalRevenue' => number_format($totalRevenue, 2),
            'search' => $search,
            'statusFilter' => $statusFilter,
        ]);
    }

    #[Route('/admin/purchases/{id}/update-status', name: 'admin_update_order_status', methods: ['POST'])]
    public function updateOrderStatus(
        Request $request,
        Order $order,
        EntityManagerInterface $entityManager
    ): JsonResponse {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');

        $newStatus = $request->request->get('status');
        $validStatuses = ['pending', 'processed', 'shipped', 'delivered', 'canceled'];

        if (!in_array($newStatus, $validStatuses)) {
            return new JsonResponse(['error' => 'Invalid status'], 400);
        }

        $originalStatus = $order->getStatus();
        $order->setStatus($newStatus);

        if (in_array($newStatus, ['processed', 'delivered']) && $originalStatus !== $newStatus) {
            foreach ($order->getOrderItems() as $item) {
                $book = $item->getBook();
                $newQuantity = $book->getQuantity() - $item->getQuantity();
                if ($newQuantity < 0) {
                    return new JsonResponse(['error' => 'Insufficient stock for ' . $book->getTitle()], 400);
                }
                $book->setQuantity($newQuantity);
                $entityManager->persist($book);
            }
        }

        $entityManager->persist($order);
        $entityManager->flush();

        return new JsonResponse(['success' => true, 'status' => $newStatus]);
    }

    #[Route('/admin/users', name: 'admin_users', methods: ['GET'])]
    public function users(UserRepository $userRepository): Response
    {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');
        $users = $userRepository->findAll();
        $totalUsers = count($users);
        $confirmedUsers = count(array_filter($users, fn($user) => $user->isConfirmed()));

        return $this->render('admin/users/index.html.twig', [
            'users' => $users,
            'totalUsers' => $totalUsers,
            'confirmedUsers' => $confirmedUsers,
        ]);
    }

    #[Route('/admin/users/{id}/edit', name: 'admin_users_edit', methods: ['GET', 'POST'], requirements: ['id' => '\d+'])]
    public function editUser(Request $request, User $user, EntityManagerInterface $entityManager): Response
    {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');

        if ($request->isMethod('POST')) {
            $roles = $request->request->get('roles', []);
            $isConfirmed = $request->request->get('isConfirmed') === '1';

            // Ensure ROLE_USER is always present
            if (!in_array('ROLE_USER', $roles)) {
                $roles[] = 'ROLE_USER';
            }
            $roles = array_unique($roles);

            $user->setRoles($roles);
            $user->setIsConfirmed($isConfirmed);
            $entityManager->persist($user);
            $entityManager->flush();

            $this->addFlash('success', 'User updated successfully!');
            return $this->redirectToRoute('admin_users');
        }

        return $this->render('admin/users/edit.html.twig', [
            'user' => $user,
        ]);
    }

    #[Route('/admin/users/{id}/delete', name: 'admin_users_delete', methods: ['POST'], requirements: ['id' => '\d+'])]
    public function deleteUser(Request $request, User $user, EntityManagerInterface $entityManager): Response
    {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');

        if ($this->isCsrfTokenValid('delete' . $user->getId(), $request->request->get('_token'))) {
            // Prevent deleting the current admin user
            if ($user->getId() === $this->getUser()->getId()) {
                $this->addFlash('error', 'You cannot delete your own account!');
                return $this->redirectToRoute('admin_users');
            }

            $entityManager->remove($user);
            $entityManager->flush();
            $this->addFlash('success', 'User deleted successfully!');
        }

        return $this->redirectToRoute('admin_users');
    }

    #[Route('/admin/chatbot', name: 'admin_chatbot', methods: ['POST'])]
    public function chatbot(Request $request, OrderRepository $orderRepository, BookRepository $bookRepository, CategoryRepository $categoryRepository, UserRepository $userRepository): JsonResponse
    {
        $this->logger->info('Chatbot endpoint called', ['query' => $request->request->get('query')]);

        try {
            $this->denyAccessUnlessGranted('ROLE_ADMIN');

            $query = $request->request->get('query');
            if (!$query) {
                $this->logger->warning('No query provided in chatbot request');
                return new JsonResponse(['error' => 'No query provided'], 400);
            }
            $context = "You are an admin assistant for Book Haven. Use the following data to answer the query: '$query'. ";
            $startDate = (new \DateTime())->modify('-30 days');
            $endDate = new \DateTime();
            $endDate->setTime(23, 59, 59);
            $orders = $orderRepository->createQueryBuilder('o')
                ->where('o.createdAt >= :startDate')
                ->andWhere('o.createdAt <= :endDate')
                ->setParameter('startDate', $startDate)
                ->setParameter('endDate', $endDate)
                ->getQuery()
                ->getResult();
            $context .= "Recent orders (last 30 days): " . json_encode(array_map(fn($order) => [
                'id' => $order->getId(),
                'total' => $order->getTotal(),
                'status' => $order->getStatus(),
                'createdAt' => $order->getCreatedAt()->format('Y-m-d'),
            ], $orders)) . ". ";

            $books = $bookRepository->findAll();
            $context .= "Books: " . json_encode(array_map(fn($book) => [
                'title' => $book->getTitle(),
                'price' => $book->getPrice(),
                'quantity' => $book->getQuantity(),
            ], $books)) . ". ";
            $categories = $categoryRepository->findAll();
            $context .= "Categories: " . json_encode(array_map(fn($category) => [
                'name' => $category->getLabel(),
                'bookCount' => count($category->getBooks()),
            ], $categories)) . ". ";

            $users = $userRepository->findAll();
            $context .= "Users: " . json_encode(array_map(fn($user) => [
                'email' => $user->getEmail(),
                'roles' => $user->getRoles(),
                'confirmed' => $user->isConfirmed(),
            ], $users)) . ". ";

            // Validate API key
            $apiKey = $this->getParameter('gemini_api_key');
            if (empty($apiKey)) {
                $this->logger->error('Gemini API key is not configured');
                return new JsonResponse(['error' => 'API key not configured'], 500);
            }
            $this->logger->info('Gemini API key retrieved successfully');

            // Call Gemini API
            $client = new Client();
            $this->logger->info('Sending request to Gemini API', ['endpoint' => 'https://generativelanguage.googleapis.com/v1beta/models/gemini-2.0-flash:generateContent']);
            $response = $client->post('https://generativelanguage.googleapis.com/v1beta/models/gemini-2.0-flash:generateContent', [
                'query' => ['key' => $apiKey],
                'headers' => [
                    'Content-Type' => 'application/json',
                ],
                'json' => [
                    'contents' => [
                        [
                            'parts' => [
                                ['text' => $context . "Respond to the query: '$query'. Provide a concise and accurate response based on the provided data."]
                            ]
                        ]
                    ],
                    'generationConfig' => [
                        'temperature' => 0.7,
                        'maxOutputTokens' => 200,
                    ],
                ],
                'http_errors' => false,
            ]);

            $statusCode = $response->getStatusCode();
            $this->logger->info('Gemini API response received', ['statusCode' => $statusCode]);

            if ($statusCode >= 200 && $statusCode < 300) {
                $result = json_decode($response->getBody()->getContents(), true);
                if (json_last_error() !== JSON_ERROR_NONE) {
                    $this->logger->error('Failed to decode Gemini API response', ['error' => json_last_error_msg()]);
                    return new JsonResponse(['error' => 'Failed to decode API response'], 500);
                }

                $reply = $result['candidates'][0]['content']['parts'][0]['text'] ?? 'Sorry, I couldn’t process your request.';
                $this->logger->info('Gemini API reply extracted', ['reply' => $reply]);
            } else {
                $responseBody = $response->getBody()->getContents();
                $this->logger->error('Gemini API request failed', ['statusCode' => $statusCode, 'response' => $responseBody]);
                $reply = 'Error: API request failed with status ' . $statusCode . '. ' . $responseBody;
            }
        } catch (RequestException $e) {
            $errorMessage = 'Error: Failed to connect to the AI service. ' . ($e->hasResponse() ? $e->getResponse()->getBody()->getContents() : $e->getMessage());
            $this->logger->error('Guzzle RequestException in chatbot', ['exception' => $e->getMessage()]);
            $reply = $errorMessage;
        } catch (\Exception $e) {
            $this->logger->error('Unexpected exception in chatbot', ['exception' => $e->getMessage(), 'trace' => $e->getTraceAsString()]);
            $reply = 'Error: An unexpected issue occurred. ' . $e->getMessage();
        }

        return new JsonResponse(['reply' => $reply]);
    }
}
