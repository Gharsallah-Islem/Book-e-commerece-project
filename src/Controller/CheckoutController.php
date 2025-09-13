<?php

namespace App\Controller;

use App\Entity\Order;
use App\Entity\OrderItem;
use App\Entity\Payment;
use App\Entity\User;
use App\Form\CheckoutType;
use App\Service\CartService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mime\Email;
use Symfony\Component\Routing\Annotation\Route;
use Stripe\Stripe;
use Stripe\Charge;
use Stripe\Customer;

class CheckoutController extends AbstractController
{
    #[Route('/checkout', name: 'app_checkout', methods: ['GET', 'POST'])]
    public function index(Request $request, CartService $cartService, EntityManagerInterface $entityManager, MailerInterface $mailer): Response
    {
        $user = $this->getUser();
        if (!$user instanceof User) {
            $this->addFlash('error', 'Invalid user session. Please log in again.');
            return $this->redirectToRoute('app_login');
        }

        $cart = $cartService->getCart();
        if (empty($cart)) {
            $this->addFlash('error', 'Your cart is empty.');
            return $this->redirectToRoute('app_book_catalog');
        }

        $order = new Order();
        $order->setUser($user);
        $order->setTotal($cartService->getTotal());
        $order->setStatus('pending');
        $order->setCreatedAt(new \DateTimeImmutable());

        $hasInsufficientStock = false;
        foreach ($cart as $item) {
            $book = $item['book'];
            if ($book->getQuantity() < $item['quantity']) {
                $hasInsufficientStock = true;
                $this->addFlash('error', 'Not enough stock for ' . $book->getTitle() . '. Available: ' . $book->getQuantity());
            }
            $orderItem = new OrderItem();
            $book = $entityManager->find(get_class($book), $book->getId());
            $orderItem->setBook($book);
            $orderItem->setQuantity($item['quantity']);
            $orderItem->setUnitPrice((float) $book->getPrice());
            $order->addOrderItem($orderItem);
        }

        if ($hasInsufficientStock) {
            return $this->redirectToRoute('app_checkout');
        }

        $form = $this->createForm(CheckoutType::class, $order);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $payment = new Payment();
            $payment->setOrder($order);
            $payment->setAmount($order->getTotal());
            $payment->setMethod($order->getPaymentMethod());

            if ($order->getPaymentMethod() === 'stripe') {
                Stripe::setApiKey($_ENV['STRIPE_SECRET_KEY']);

                $stripeToken = $request->request->get('stripeToken');
                if (!$stripeToken) {
                    $this->addFlash('error', 'Payment token is missing. Please try again.');
                    return $this->redirectToRoute('app_checkout');
                }

                try {
                    $customer = Customer::create([
                        'email' => $user->getEmail(),
                        'source' => $stripeToken,
                    ]);

                    $entityManager->persist($order);
                    $entityManager->flush();

                    $charge = Charge::create([
                        'amount' => (int) ($order->getTotal() * 100),
                        'currency' => 'usd',
                        'customer' => $customer->id,
                        'description' => 'Order #' . ($order->getId() ?? 'pending') . ' - Book Haven Purchase',
                    ]);

                    $payment->setStatus('completed');
                    $payment->setTransactionId($charge->id);
                } catch (\Exception $e) {
                    $this->addFlash('error', 'Payment failed: ' . $e->getMessage());
                    return $this->redirectToRoute('app_checkout');
                }
            } else {
                $payment->setStatus('pending');
                $payment->setTransactionId(null);
                $entityManager->persist($order);
                $entityManager->flush();
            }

            $order->setPayment($payment);
            $entityManager->persist($payment);
            $entityManager->flush();

            try {
                $email = (new Email())
                    ->from('achrefbenbelgacem2@gmail.com')
                    ->to($user->getEmail())
                    ->subject('Your Book Haven Order Confirmation #' . $order->getId())
                    ->html($this->renderView('email/order_confirmation.html.twig', [
                        'order' => $order,
                    ]));
                $mailer->send($email);
            } catch (TransportExceptionInterface $e) {
                $this->addFlash('warning', 'Order placed, but failed to send confirmation email: ' . $e->getMessage());
            }

            $cartService->clear();

            $this->addFlash('success', 'Order placed successfully! Order #' . $order->getId());
            return $this->redirectToRoute('app_order_confirmation', ['id' => $order->getId()]);
        }

        return $this->render('checkout/index.html.twig', [
            'form' => $form->createView(),
            'cart' => $cart,
            'total' => $cartService->getTotal(),
            'stripe_public_key' => $_ENV['STRIPE_PUBLIC_KEY'],
        ]);
    }
}
