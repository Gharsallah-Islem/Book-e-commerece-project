<?php

namespace App\Service;

use App\Entity\Book;
use Symfony\Component\HttpFoundation\Session\SessionInterface;

class CartService
{
    private $session;
    private const CART_KEY = 'cart';

    public function __construct(SessionInterface $session)
    {
        $this->session = $session;
    }

    public function add(int $bookId, Book $book, int $quantity): void
    {
        $cart = $this->getCart();
        if (isset($cart[$bookId])) {
            $cart[$bookId]['quantity'] += $quantity;
        } else {
            $cart[$bookId] = [
                'book' => $book,
                'quantity' => $quantity,
                'unitPrice' => (float) $book->getPrice(),
            ];
        }
        $this->session->set(self::CART_KEY, $cart);
    }

    public function update(int $bookId, int $quantity): void
    {
        $cart = $this->getCart();
        if (isset($cart[$bookId])) {
            if ($quantity > 0) {
                $cart[$bookId]['quantity'] = $quantity;
                $this->session->set(self::CART_KEY, $cart);
            } else {
                $this->remove($bookId);
            }
        }
    }

    public function remove(int $bookId): void
    {
        $cart = $this->getCart();
        if (isset($cart[$bookId])) {
            unset($cart[$bookId]);
            $this->session->set(self::CART_KEY, $cart);
        }
    }

    public function getCart(): array
    {
        return $this->session->get(self::CART_KEY, []);
    }

    public function getTotal(): float
    {
        $total = 0.0;
        foreach ($this->getCart() as $item) {
            $total += $item['unitPrice'] * $item['quantity'];
        }
        return $total;
    }

    public function getTotalItems(): int
    {
        return array_reduce($this->getCart(), fn($sum, $item) => $sum + $item['quantity'], 0);
    }

    public function clear(): void
    {
        $this->session->set(self::CART_KEY, []);
    }
}
