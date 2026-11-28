<?php

declare(strict_types=1);

namespace Stijnhau\ForumBundle\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * A topic (with_title) or a reply/edit (without). The rules are checked by
 * the Forum service, not here, so they're identical for every client.
 */
final class PostType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        if ($options['with_title']) {
            $builder->add('title', TextType::class, [
                'label' => 'form.title',
                'attr' => ['maxlength' => 150],
            ]);
        }
        $builder->add('body', TextareaType::class, [
            'label' => 'form.body',
            'attr' => ['rows' => 8, 'data-forum-editor' => ''],
        ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'with_title' => false,
            'translation_domain' => 'stijnhau_forum',
            'required' => false,
        ]);
        $resolver->setAllowedTypes('with_title', 'bool');
    }
}
