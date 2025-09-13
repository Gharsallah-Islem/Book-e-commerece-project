<?php

namespace App\Controller;

use App\Repository\BookRepository;
use App\Repository\CategoryRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;

class HomeController extends AbstractController
{
    #[Route('/', name: 'app_home', methods: ['GET'])]
    public function index(BookRepository $bookRepository, CategoryRepository $categoryRepository, Request $request): Response
    {
        $featuredBooks = $bookRepository->findRandomBooks(4);

        $categories = $categoryRepository->findAll();

        $trendingBooks = $bookRepository->findRandomBooks(6);

        $deals = $bookRepository->findBy([], ['price' => 'ASC'], 4);

        $searchQuery = $request->query->get('q', '');
        $searchResults = [];
        if ($searchQuery) {
            $searchResults = $bookRepository->findBySearchQuery($searchQuery);
        }

        $testimonials = [
            [
                'name' => 'Amelia Carter',
                'avatar' => 'https://placehold.co/80x80/1a365d/ffffff?text=AC',
                'quote' => 'Book Haven has an incredible selection! I found rare editions I couldn’t find anywhere else.',
                'rating' => 5,
            ],
            [
                'name' => 'Liam Zhang',
                'avatar' => 'https://placehold.co/80x80/2a4365/ffffff?text=LZ',
                'quote' => 'The customer service is top-notch. My order arrived faster than expected, beautifully packaged!',
                'rating' => 5,
            ],
            [
                'name' => 'Sofia Alvarez',
                'avatar' => 'https://placehold.co/80x80/3a506b/ffffff?text=SA',
                'quote' => 'I love the curated recommendations. Every book I’ve bought here has been a delight to read.',
                'rating' => 4,
            ],
            [
                'name' => 'Ethan Brooks',
                'avatar' => 'https://placehold.co/80x80/1a365d/ffffff?text=EB',
                'quote' => 'A seamless shopping experience with a gorgeous website. Highly recommend Book Haven!',
                'rating' => 5,
            ],
        ];

        return $this->render('home/index.html.twig', [
            'featured_books' => $featuredBooks,
            'categories' => $categories,
            'trending_books' => $trendingBooks,
            'deals' => $deals,
            'search_query' => $searchQuery,
            'search_results' => $searchResults,
            'testimonials' => $testimonials,
        ]);
    }
}
