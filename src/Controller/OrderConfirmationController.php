<?php

namespace App\Controller;

use App\Entity\Order;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;

class OrderConfirmationController extends AbstractController
{
    #[Route('/order/confirmation/{id}', name: 'app_order_confirmation', methods: ['GET'])]
    public function index(Order $order): Response
    {
        if ($order->getUser() !== $this->getUser()) {
            throw $this->createAccessDeniedException('You do not have access to this order.');
        }

        return $this->render('order/confirmation.html.twig', [
            'order' => $order,
        ]);
    }
}
