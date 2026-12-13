<?php

namespace App\Form;

use App\Form\Model\NewConferenceData;
use App\Repository\GroupRepository;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\Extension\Core\Type\TimezoneType;
use Symfony\Component\Form\Extension\Core\Type\UrlType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * @extends AbstractType<NewConferenceData>
 */
final class NewConferenceType extends AbstractType
{
    public function __construct(
        private readonly GroupRepository $groups,
    ) {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('scheduleUrl', UrlType::class, [
            'label' => 'admin.conference.field.schedule_url',
            'help' => 'admin.conference.field.schedule_url_help',
            'default_protocol' => null,
            'empty_data' => '',
            'attr' => ['placeholder' => 'https://…/schedule.json'],
        ]);
        ConferenceType::addRefreshInterval($builder);
        $builder
            ->add('title', TextType::class, [
                'label' => 'admin.conference.field.title',
                'help' => 'admin.conference.field.title_help_new',
                'required' => false,
            ])
            ->add('slug', TextType::class, [
                'label' => 'admin.conference.field.slug',
                'help' => 'admin.conference.field.slug_help_new',
                'required' => false,
            ])
            ->add('timeZone', TimezoneType::class, [
                'label' => 'admin.conference.field.time_zone',
                'help' => 'admin.conference.field.time_zone_help',
                'placeholder' => 'admin.conference.field.time_zone_placeholder',
                'required' => false,
            ]);
        ConferenceType::addGroups($builder, $this->groups->findAllOrderedByName());
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => NewConferenceData::class]);
    }
}
