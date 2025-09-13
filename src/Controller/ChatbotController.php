<?php

namespace App\Controller;

use App\Repository\OrderRepository;
use App\Repository\BookRepository;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Annotation\Route;

class ChatbotController extends AbstractController
{
    #[Route('/api/chatbot', name: 'chatbot_handle', methods: ['POST'])]
    public function handle(Request $request, OrderRepository $orderRepository, BookRepository $bookRepository, LoggerInterface $logger): JsonResponse
    {
        $data = json_decode($request->getContent(), true);
        $logger->debug('Chatbot webhook request:', $data); // Log the incoming request for debugging

        // Ensure queryResult exists
        $queryResult = $data['queryResult'] ?? [];
        $intent = $queryResult['intent']['displayName'] ?? 'Default Fallback Intent';
        $parameters = $queryResult['parameters'] ?? [];
        $responseText = '';

        if ($intent === 'GetSalesData') {
            if (!$this->isGranted('ROLE_ADMIN')) {
                $responseText = "Sorry, only admins can access sales data.";
            } else {
                $startDate = isset($parameters['date-period']['startDate'])
                    ? new \DateTime($parameters['date-period']['startDate'])
                    : (new \DateTime())->modify('-1 month');
                $endDate = isset($parameters['date-period']['endDate'])
                    ? new \DateTime($parameters['date-period']['endDate'])
                    : new \DateTime();

                $orders = $orderRepository->createQueryBuilder('o')
                    ->where('o.createdAt >= :startDate')
                    ->andWhere('o.createdAt <= :endDate')
                    ->setParameter('startDate', $startDate)
                    ->setParameter('endDate', $endDate)
                    ->getQuery()
                    ->getResult();

                $revenue = array_sum(array_map(fn($order) => $order->getTotal(), $orders));
                $responseText = "The total revenue from {$startDate->format('Y-m-d')} to {$endDate->format('Y-m-d')} is \${$revenue}.";
            }
        } elseif ($intent === 'RecommendBook') {
            $genre = $parameters['genre'] ?? 'fiction';
            $price = isset($parameters['price']) ? (float)$parameters['price'] : null;

            $queryBuilder = $bookRepository->createQueryBuilder('b')
                ->join('b.category', 'c')
                ->where('c.name LIKE :genre')
                ->setParameter('genre', "%{$genre}%");

            if ($price !== null) {
                $queryBuilder->andWhere('b.price <= :price')
                    ->setParameter('price', $price);
            }

            $books = $queryBuilder->setMaxResults(3)
                ->getQuery()
                ->getResult();

            $bookTitles = array_map(fn($book) => $book->getTitle(), $books);
            $responseText = $bookTitles
                ? "Here are some {$genre} books: " . implode(', ', $bookTitles) . "."
                : "Sorry, I couldn't find any {$genre} books.";
        } elseif ($intent === 'TrackOrder') {
            if (!$this->getUser()) {
                $responseText = "Please log in to track your order.";
            } else {
                $orderId = $parameters['orderId'] ?? null;
                if (!$orderId) {
                    $responseText = "Please provide an order ID.";
                } else {
                    $order = $orderRepository->findOneBy(['id' => $orderId, 'user' => $this->getUser()]);
                    $responseText = $order
                        ? "Your order #{$orderId} is currently {$order->getStatus()}."
                        : "I couldn't find order #{$orderId}. Please check the ID and try again.";
                }
            }
        } else {
            $responseText = "I didn't understand that. Can you try again?";
        }

        return new JsonResponse([
            'fulfillmentText' => $responseText
        ]);
    }
}
