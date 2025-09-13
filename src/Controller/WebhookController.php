<?php

namespace App\Controller;

use App\Repository\OrderRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Annotation\Route;

class WebhookController extends AbstractController
{
    #[Route('/webhook', name: 'dialogflow_webhook', methods: ['POST'])]
    public function handleWebhook(Request $request, OrderRepository $orderRepository): JsonResponse
    {
        // Parse the Dialogflow request
        $data = json_decode($request->getContent(), true);
        $queryText = $data['queryResult']['queryText'] ?? '';
        $parameters = $data['queryResult']['parameters'] ?? [];

        // Default response
        $fulfillmentText = 'Sorry, I couldn’t process your request. Please try again or specify a date range like "March 2025".';

        // Handle intent to fetch revenue for a specific date period
        if (isset($parameters['date-period'])) {
            $datePeriod = $parameters['date-period'];
            // Extract start and end dates from the date-period (e.g., "2025-03-01/2025-03-31")
            $dates = explode('/', $datePeriod);
            if (count($dates) === 2) {
                try {
                    $startDate = new \DateTime($dates[0]);
                    $endDate = new \DateTime($dates[1]);
                    $endDate->setTime(23, 59, 59);

                    // Fetch orders within the date range
                    $orders = $orderRepository->createQueryBuilder('o')
                        ->where('o.createdAt >= :startDate')
                        ->andWhere('o.createdAt <= :endDate')
                        ->setParameter('startDate', $startDate)
                        ->setParameter('endDate', $endDate)
                        ->getQuery()
                        ->getResult();

                    $totalRevenue = array_sum(array_map(fn($order) => $order->getTotal(), $orders));

                    if ($totalRevenue > 0) {
                        // Format the month for the response
                        $monthName = $startDate->format('F Y');
                        $fulfillmentText = "The revenue for {$monthName} was \${$totalRevenue}.";
                    } else {
                        $monthName = $startDate->format('F Y');
                        $fulfillmentText = "No sales data available for {$monthName}.";
                    }
                } catch (\Exception $e) {
                    $fulfillmentText = 'I encountered an error while fetching the revenue. Please try again later.';
                }
            } else {
                $fulfillmentText = 'I couldn’t understand the date range. Please specify a month and year, like "March 2025".';
            }
        }

        // Return the response with CORS headers
        $response = new JsonResponse([
            'fulfillmentText' => $fulfillmentText,
        ]);
        $response->headers->set('Access-Control-Allow-Origin', '*');
        return $response;
    }
}
