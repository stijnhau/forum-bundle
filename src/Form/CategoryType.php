<?php

declare(strict_types=1);

namespace Stijnhau\ForumBundle\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class CategoryType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('name', TextType::class, ['label' => 'form.name', 'attr' => ['maxlength' => 100]])
            ->add('description', TextType::class, ['label' => 'form.description', 'attr' => ['maxlength' => 255]])
            ->add('position', IntegerType::class, ['label' => 'form.position', 'help' => 'form.position_help']);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'translation_domain' => 'stijnhau_forum',
            'required' => false,
        ]);
    }
}
