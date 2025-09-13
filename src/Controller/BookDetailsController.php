<?php

namespace App\Controller;

use App\Entity\Book;
use App\Repository\BookRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;

class BookDetailsController extends AbstractController
{
    #[Route('/book-details/{id}', name: 'app_book_details', methods: ['GET'])]
    public function show(Book $book): Response
    {
        if (!$book) {
            $this->addFlash('error', 'Book not found.');
            return $this->redirectToRoute('app_book_catalog');
        }

        return $this->render('book_details/show.html.twig', [
            'book' => $book,
        ]);
    }

    #[Route('/book-details/{id}/json', name: 'app_book_details_json', methods: ['GET'])]
    public function getBookDetails(int $id, BookRepository $bookRepository): JsonResponse
    {
        $book = $bookRepository->find($id);
        if (!$book) {
            return $this->json(['error' => 'Book not found'], 404);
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
