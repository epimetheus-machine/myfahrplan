<?php

namespace App\Form;

use App\Entity\TalkComment;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * @extends AbstractType<array{body: string}>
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
    }
}
