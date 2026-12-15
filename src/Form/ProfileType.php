<?php

namespace App\Form;

use App\Entity\User;
use App\Entity\Visibility;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * @extends AbstractType<User>
 */
final class ProfileType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('displayName', TextType::class, [
            'label' => 'registration.display_name',
            'help' => 'registration.display_name_help',
            // An empty field must not set null on the non-nullable property.
            'empty_data' => '',
            'constraints' => [new Assert\NotBlank(), new Assert\Length(max: 100)],
            'attr' => ['autocomplete' => 'nickname'],
        ]);

        $builder->add('defaultVisibility', EnumType::class, [
            'label' => 'account.default_visibility',
            // Only new marks and notes take it: say how to change the others.
            'help' => $options['has_marks'] ? 'account.default_visibility_help_marks' : 'account.default_visibility_help',
            'class' => Visibility::class,
            'expanded' => true,
            'choice_label' => static fn (Visibility $visibility): string => 'account.visibility.'.$visibility->value,
        ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => User::class, 'has_marks' => false]);
        $resolver->setAllowedTypes('has_marks', 'bool');
    }
}
