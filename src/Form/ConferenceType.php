<?php

namespace App\Form;

use App\Entity\Conference;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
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
        $builder->add('active', CheckboxType::class, [
            'label' => 'admin.conference.field.active',
            'help' => 'admin.conference.field.active_help',
            'required' => false,
        ]);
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

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => Conference::class]);
    }
}
