<?php

namespace App\Form;

use App\Entity\TalkComment;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * @extends AbstractType<array{body: string, shared?: bool}>
 */
final class TalkCommentType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('body', TextareaType::class, [
            'label' => 'talk.comment.body',
            'help' => 'talk.comment.body_help',
            'empty_data' => '',
            'attr' => ['rows' => 4, 'maxlength' => TalkComment::MAX_LENGTH],
            'constraints' => [new Assert\NotBlank(normalizer: 'trim'), new Assert\Length(max: TalkComment::MAX_LENGTH)],
        ]);

        if ($options['can_share']) {
            $builder->add('shared', CheckboxType::class, [
                'label' => 'talk.comment.share',
                'required' => false,
            ]);
        }
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        // Only users in a group can share comments.
        $resolver->setDefault('can_share', false);
        $resolver->setAllowedTypes('can_share', 'bool');
    }
}
