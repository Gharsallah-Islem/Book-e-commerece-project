<?php

namespace App\Form;

use App\Entity\Category;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\NumberType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

class SearchType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('title', TextType::class, [
                'required' => false,
                'attr' => [
                    'placeholder' => 'Search by title...',
                    'class' => 'w-full p-3 rounded-xl border border-gray-200 focus:outline-none focus:ring-2 focus:ring-indigo-600 bg-white shadow-sm text-sm text-gray-800 font-inter transition-all duration-300'
                ],
            ])
            ->add('author', TextType::class, [
                'required' => false,
                'attr' => [
                    'placeholder' => 'Search by author...',
                    'class' => 'w-full p-3 rounded-xl border border-gray-200 focus:outline-none focus:ring-2 focus:ring-indigo-600 bg-white shadow-sm text-sm text-gray-800 font-inter transition-all duration-300'
                ],
            ])
            ->add('category', EntityType::class, [
                'class' => Category::class,
                'choice_label' => 'label',
                'placeholder' => 'Select a category',
                'required' => false,
                'choice_value' => 'id', // Ensures the form submits the category ID
                'attr' => [
                    'class' => 'w-full p-3 rounded-xl border border-gray-200 focus:outline-none focus:ring-2 focus:ring-indigo-600 bg-white shadow-sm text-sm text-gray-800 font-inter transition-all duration-300'
                ],
            ])
            ->add('price_min', NumberType::class, [
                'required' => false,
                'attr' => [
                    'placeholder' => 'Min price',
                    'class' => 'w-full p-3 rounded-xl border border-gray-200 focus:outline-none focus:ring-2 focus:ring-indigo-600 bg-white shadow-sm text-sm text-gray-800 font-inter transition-all duration-300',
                    'min' => 0,
                    'step' => '0.01'
                ],
            ])
            ->add('price_max', NumberType::class, [
                'required' => false,
                'attr' => [
                    'placeholder' => 'Max price',
                    'class' => 'w-full p-3 rounded-xl border border-gray-200 focus:outline-none focus:ring-2 focus:ring-indigo-600 bg-white shadow-sm text-sm text-gray-800 font-inter transition-all duration-300',
                    'min' => 0,
                    'step' => '0.01'
                ],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'method' => 'GET',
            'csrf_protection' => false,
        ]);
    }
}
