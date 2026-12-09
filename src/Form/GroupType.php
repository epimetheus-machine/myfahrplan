<?php

namespace App\Form;

use App\Entity\Conference;
use App\Entity\Group;
use App\Repository\ConferenceRepository;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * @extends AbstractType<Group>
 */
final class GroupType extends AbstractType
{
    public function __construct(
        private readonly ConferenceRepository $conferences,
    ) {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('name', TextType::class, [
                'label' => 'admin.group.name',
                'empty_data' => '',
                'attr' => ['maxlength' => 100],
            ])
            ->add('description', TextareaType::class, [
                'label' => 'admin.group.description',
                'help' => 'admin.group.description_help',
                'required' => false,
                'attr' => ['rows' => 2, 'maxlength' => 500],
            ]);

        $conferences = $this->conferences->findAllOrdered();
        if ([] !== $conferences) {
            $builder->add('conferences', EntityType::class, [
                'label' => 'admin.group.conferences',
                'help' => 'admin.group.conferences_help',
                'class' => Conference::class,
                'choices' => $conferences,
                'choice_label' => 'title',
                'choice_translation_domain' => false,
                'multiple' => true,
                'expanded' => true,
                'required' => false,
                // Changed through addConference() and removeConference().
                'by_reference' => false,
            ]);
        }
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => Group::class]);
    }
}
