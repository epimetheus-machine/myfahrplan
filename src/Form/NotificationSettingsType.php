<?php

namespace App\Form;

use App\Entity\NotificationType;
use App\Form\Model\NotificationSettingsData;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\Extension\Core\Type\UrlType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\FormView;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * @extends AbstractType<NotificationSettingsData>
 */
final class NotificationSettingsType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        foreach (['email', 'ntfy'] as $channel) {
            $builder->add($channel, EnumType::class, [
                'label' => 'account.notifications.'.$channel,
                'class' => NotificationType::class,
                'multiple' => true,
                'expanded' => true,
                'required' => false,
                'choice_label' => static fn (NotificationType $type): string => 'account.notifications.type.'.$type->value,
            ]);
        }

        $builder->add('ntfyUrl', UrlType::class, [
            'label' => 'account.notifications.ntfy_url',
            'help' => 'account.notifications.ntfy_url_help',
            'required' => false,
            'default_protocol' => null,
            'attr' => ['placeholder' => 'https://ntfy.sh/…', 'autocomplete' => 'off', 'spellcheck' => 'false'],
        ]);
        $builder->add('ntfyToken', PasswordType::class, [
            'label' => 'account.notifications.ntfy_token',
            'required' => false,
            'attr' => ['autocomplete' => 'off'],
        ]);
        $builder->add('removeNtfyToken', CheckboxType::class, [
            'label' => 'account.notifications.ntfy_token_remove',
            'required' => false,
        ]);
    }

    public function finishView(FormView $view, FormInterface $form, array $options): void
    {
        $hasToken = $form->getData()->hasNtfyToken;
        $view->children['ntfyToken']->vars['help'] = $hasToken ? 'account.notifications.ntfy_token_help_stored' : 'account.notifications.ntfy_token_help';
        // Only offered while a token is stored.
        if (!$hasToken) {
            $view->children['removeNtfyToken']->setRendered();
        }
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => NotificationSettingsData::class]);
    }
}
