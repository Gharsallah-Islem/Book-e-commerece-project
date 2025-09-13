<?php

namespace App\Controller;

use App\Entity\Book;
use App\Service\CartService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\Validator\Constraints as Assert;

#[Route('/cart')]
class CartController extends AbstractController
{
    #[Route('/add/{id}', name: 'app_cart_add', methods: ['POST'])]
    public function add(Book $book, Request $request, CartService $cartService): Response
    {
        $isAjax = $request->headers->get('X-Requested-With') === 'XMLHttpRequest';
        $quantity = (int) $request->request->get('quantity', 1);

        if ($quantity < 1) {
            if ($isAjax) {
                return new JsonResponse(['success' => false, 'message' => 'Quantity must be at least 1.'], 400);
            }
            $this->addFlash('error', 'Quantity must be at least 1.');
            return $this->redirectToRoute('app_book_catalog');
        }

        try {
            $cartService->add($book->getId(), $book, $quantity);
            if ($isAjax) {
                return new JsonResponse([
                    'success' => true,
                    'message' => 'Book added to cart!',
                    'cartCount' => $cartService->getTotalItems()
                ]);
            }
            $this->addFlash('success', 'Book added to cart!');
        } catch (\Exception $e) {
            if ($isAjax) {
                return new JsonResponse(['success' => false, 'message' => 'Could not add item to cart: ' . $e->getMessage()], 500);
            }
            $this->addFlash('error', 'Could not add item to cart: ' . $e->getMessage());
        }

        return $this->redirectToRoute('app_cart_index');
    }

    #[Route('/', name: 'app_cart_index', methods: ['GET'])]
    public function index(CartService $cartService): Response
    {
        $cart = $cartService->getCart();
        $forms = [];

        foreach ($cart as $bookId => $item) {
            $formBuilder = $this->createFormBuilder(
                ['quantity' => $item['quantity']],
                [
                    'action' => $this->generateUrl('app_cart_update', ['id' => $bookId]),
                    'method' => 'POST',
                ]
            )
                ->add('quantity', \Symfony\Component\Form\Extension\Core\Type\NumberType::class, [
                    'data' => $item['quantity'],
                    'attr' => [
                        'min' => 1,
                        'class' => 'w-16 p-2 border border-gray-300 rounded-lg text-gray-900 font-inter focus:ring-2 focus:ring-purple-500 quantity-input',
                    ],
                    'constraints' => [
                        new Assert\GreaterThanOrEqual(['value' => 1, 'message' => 'Quantity must be at least 1.']),
                    ],
                ]);

            $forms[$bookId] = $formBuilder->getForm()->createView();
        }

        return $this->render('cart/index.html.twig', [
            'cart' => $cart,
            'total' => $cartService->getTotal(),
            'updateForms' => $forms,
        ]);
    }

    #[Route('/update/{id}', name: 'app_cart_update', methods: ['POST'])]
    public function update(Book $book, Request $request, CartService $cartService): Response
    {
        $isAjax = $request->headers->get('X-Requested-With') === 'XMLHttpRequest';
        $formBuilder = $this->createFormBuilder(
            ['quantity' => 1],
            [
                'action' => $this->generateUrl('app_cart_update', ['id' => $book->getId()]),
                'method' => 'POST',
            ]
        )
            ->add('quantity', \Symfony\Component\Form\Extension\Core\Type\NumberType::class, [
                'attr' => [
                    'min' => 1,
                    'class' => 'w-16 p-2 border border-gray-300 rounded-lg text-gray-900 font-inter focus:ring-2 focus:ring-purple-500 quantity-input',
                ],
                'constraints' => [
                    new Assert\GreaterThanOrEqual(['value' => 1, 'message' => 'Quantity must be at least 1.']),
                ],
            ]);

        $form = $formBuilder->getForm();
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $quantity = (int) $form->get('quantity')->getData();
            $cartService->update($book->getId(), $quantity);
            if ($isAjax) {
                return new JsonResponse([
                    'success' => true,
                    'message' => 'Cart updated successfully!',
                    'totalItems' => $cartService->getTotalItems(),
                    'total' => $cartService->getTotal()
                ]);
            }
            $this->addFlash('success', 'Cart updated successfully!');
        } else {
            $errors = $form->getErrors(true);
            $errorMessages = [];
            foreach ($errors as $error) {
                $errorMessages[] = $error->getMessage();
            }
            if ($isAjax) {
                return new JsonResponse(['success' => false, 'message' => implode(', ', $errorMessages)], 400);
            }
            foreach ($errorMessages as $message) {
                $this->addFlash('error', $message);
            }
        }

        return $this->redirectToRoute('app_cart_index');
    }

    #[Route('/remove/{id}', name: 'app_cart_remove', methods: ['POST'])]
    public function remove(Book $book, CartService $cartService, Request $request): Response
    {
        $isAjax = $request->headers->get('X-Requested-With') === 'XMLHttpRequest';
        $cartService->remove($book->getId());
        if ($isAjax) {
            return new JsonResponse([
                'success' => true,
                'message' => 'Book removed from cart.',
                'totalItems' => $cartService->getTotalItems(),
                'total' => $cartService->getTotal()
            ]);
        }
        $this->addFlash('success', 'Book removed from cart.');
        return $this->redirectToRoute('app_cart_index');
    }
}
