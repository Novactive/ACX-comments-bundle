<?php

/**
 * ACXCommentsBundle.
 *
 * @package   ACX\CommentsBundle
 *
 * @author    AlmaviaCX <dirtech.web@almaviacx.com>
 * @copyright 2026 Novactive
 * @license   https://github.com/Novactive/ACX-comments-bundle/blob/main/LICENSE MIT Licence
 */

declare(strict_types=1);

namespace ACX\CommentsBundle\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\Extension\Core\Type\UrlType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Email;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Constraints\Url;

final class CommentType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('body', TextareaType::class, [
                'label' => 'form.message',
                'attr' => ['maxlength' => 3000, 'rows' => 8],
                'constraints' => [new NotBlank(), new Length(['min' => 3, 'max' => 3000])],
            ])
            ->add('author', TextType::class, [
                'label' => 'form.name',
                'attr' => ['maxlength' => 80, 'autocomplete' => 'name'],
                'constraints' => [new NotBlank(), new Length(['max' => 80])],
            ])
            ->add('email', EmailType::class, [
                'label' => 'form.email',
                'attr' => ['maxlength' => 190, 'autocomplete' => 'email'],
                'constraints' => [new NotBlank(), new Email(), new Length(['max' => 190])],
            ])
            ->add('website', UrlType::class, [
                'label' => 'form.website',
                'required' => false,
                'default_protocol' => 'https',
                'attr' => ['maxlength' => 255, 'autocomplete' => 'url'],
                // N'accepte que http et https.
                'constraints' => [new Url(), new Length(['max' => 255])],
            ])
            ->add('parent', HiddenType::class, ['required' => false])
            // Honeypot : masqué aux humains, souvent rempli par les robots.
            ->add('subject_check', TextType::class, [
                'label' => 'form.trap',
                'required' => false,
                'attr' => ['tabindex' => -1, 'autocomplete' => 'off'],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['translation_domain' => 'acx_comments']);
    }
}
