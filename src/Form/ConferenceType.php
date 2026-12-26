<?php

namespace App\Form;

use App\Entity\Conference;
use App\Entity\Group;
use App\Entity\Room;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\Extension\Core\Type\TimezoneType;
use Symfony\Component\Form\Extension\Core\Type\UrlType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Edits a conference's settings. The rest of its data comes from the schedule.
 *
 * @extends AbstractType<Conference>
 */
final class ConferenceType extends AbstractType
{
    public const string SLUG_PATTERN = '/^[a-z0-9]+(?:-[a-z0-9]+)*$/';

    /** Refresh intervals in minutes, null: no automatic import. */
    public const array REFRESH_INTERVALS = [null, 15, 60, 360, 1440];

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('title', TextType::class, [
                'label' => 'admin.conference.field.title',
                'empty_data' => '',
                'constraints' => [new Assert\NotBlank(), new Assert\Length(max: 255)],
            ])
            ->add('slug', TextType::class, [
                'label' => 'admin.conference.field.slug',
                'help' => 'admin.conference.field.slug_help',
                'empty_data' => '',
                'constraints' => [new Assert\NotBlank(), new Assert\Length(max: 100), new Assert\Regex(pattern: self::SLUG_PATTERN, message: 'conference.slug.invalid')],
            ])
            ->add('scheduleUrl', UrlType::class, [
                'label' => 'admin.conference.field.schedule_url',
                'help' => 'admin.conference.field.schedule_url_help',
                'default_protocol' => null,
                'empty_data' => '',
                'constraints' => [new Assert\NotBlank(), new Assert\Url(protocols: ['http', 'https'], requireTld: true), new Assert\Length(max: 2000)],
            ]);
        self::addRefreshInterval($builder);
        $builder->add('timeZone', TimezoneType::class, [
            'label' => 'admin.conference.field.time_zone',
            'help' => 'admin.conference.field.time_zone_help',
            'constraints' => [new Assert\NotBlank(), new Assert\Timezone()],
        ]);
        $builder->add('c3navUrl', UrlType::class, [
            'label' => 'admin.conference.field.c3nav_url',
            'help' => 'admin.conference.field.c3nav_url_help',
            'default_protocol' => null,
            'required' => false,
            'constraints' => [
                new Assert\Url(protocols: ['http', 'https'], requireTld: true),
                // The link to a room is appended to it.
                new Assert\Regex(pattern: '/[?#]/', match: false, message: 'conference.c3nav_url.invalid'),
                new Assert\Length(max: 2000),
            ],
        ]);
        $builder->add('active', CheckboxType::class, [
            'label' => 'admin.conference.field.active',
            'help' => 'admin.conference.field.active_help',
            'required' => false,
        ]);
        /** @var list<Group> $groups */
        $groups = $options['groups'];
        /** @var list<Group> $selected */
        $selected = $options['selected_groups'];
        self::addGroups($builder, $groups, $selected);

        /** @var list<Room> $rooms */
        $rooms = $options['rooms'];
        if ([] !== $rooms) {
            // Rooms are not edited through the conference, so the controller applies the choice.
            $builder->add('mainStages', EntityType::class, [
                'label' => 'admin.conference.field.main_stages',
                'help' => 'admin.conference.field.main_stages_help',
                'class' => Room::class,
                'choices' => $rooms,
                'choice_label' => 'name',
                'choice_translation_domain' => false,
                'multiple' => true,
                'expanded' => true,
                'required' => false,
                'mapped' => false,
                'data' => array_values(array_filter($rooms, static fn (Room $room): bool => $room->isMainStage())),
            ]);
        }
    }

    /**
     * @param FormBuilderInterface<mixed> $builder
     */
    public static function addRefreshInterval(FormBuilderInterface $builder): void
    {
        $choices = [];
        foreach (self::REFRESH_INTERVALS as $minutes) {
            $choices['admin.conference.refresh.'.($minutes ?? 'never')] = $minutes;
        }

        $builder->add('refreshInterval', ChoiceType::class, [
            'label' => 'admin.conference.field.refresh_interval',
            'choices' => $choices,
            // Readable values instead of indexes, which ChoiceType uses because of the null choice.
            'choice_value' => static fn (?int $minutes): string => null === $minutes ? 'never' : (string) $minutes,
        ]);
    }

    /**
     * The groups whose members share marks and notes at the conference. The
     * group is the owning side, so the controller applies the choice.
     *
     * @param FormBuilderInterface<mixed> $builder
     * @param list<Group>                 $groups   all groups
     * @param list<Group>|null            $selected the groups of the conference, if the field is not mapped
     */
    public static function addGroups(FormBuilderInterface $builder, array $groups, ?array $selected = null): void
    {
        if ([] === $groups) {
            return;
        }

        $options = [
            'label' => 'admin.conference.field.groups',
            'help' => 'admin.conference.field.groups_help',
            'class' => Group::class,
            'choices' => $groups,
            'choice_label' => 'name',
            'choice_translation_domain' => false,
            'multiple' => true,
            'expanded' => true,
            'required' => false,
        ];
        if (null !== $selected) {
            $options += ['mapped' => false, 'data' => $selected];
        }
        $builder->add('groups', EntityType::class, $options);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => Conference::class, 'groups' => [], 'selected_groups' => [], 'rooms' => []]);
        $resolver->setAllowedTypes('rooms', 'array');
        $resolver->setAllowedTypes('groups', 'array');
        $resolver->setAllowedTypes('selected_groups', 'array');
    }
}
