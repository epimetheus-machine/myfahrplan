<?php

namespace App\Form;

use App\Entity\Group;
use App\Form\Model\InvitationData;
use App\Repository\GroupRepository;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * @extends AbstractType<InvitationData>
 */
final class InvitationType extends AbstractType
{
    public function __construct(
        private readonly GroupRepository $groups,
    ) {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('note', TextType::class, [
                'label' => 'admin.invitation.note',
                'help' => 'admin.invitation.note_help',
                'required' => false,
            ])
            ->add('validForDays', ChoiceType::class, [
                'label' => 'admin.invitation.valid_for',
                'choices' => [
                    'admin.invitation.valid_for_1' => 1,
                    'admin.invitation.valid_for_7' => 7,
                    'admin.invitation.valid_for_30' => 30,
                ],
            ]);

        $groups = $this->groups->findAllOrderedByName();
        if ([] !== $groups) {
            $builder->add('groups', EntityType::class, [
                'label' => 'admin.invitation.groups',
                'help' => 'admin.invitation.groups_help',
                'class' => Group::class,
                'choices' => $groups,
                'choice_label' => 'name',
                'choice_translation_domain' => false,
                'multiple' => true,
                'expanded' => true,
                'required' => false,
            ]);
        }
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => InvitationData::class]);
    }
}
