<?php

declare(strict_types=1);

namespace App\Form;

use App\Dto\CheckoutData;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\DataMapperInterface;
use Symfony\Component\Form\Exception\UnexpectedTypeException;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\TelType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Formulaire de validation de commande mappé sur {@see CheckoutData} (patron « Data Mapper »).
 * L'option `include_contact` ajoute email / prénom / nom pour un invité.
 *
 * @extends AbstractType<CheckoutData>
 */
final class CheckoutFormType extends AbstractType implements DataMapperInterface
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        if ($options['include_contact']) {
            $builder
                ->add('firstName', TextType::class, ['label' => 'Prénom', 'attr' => ['autocomplete' => 'given-name']])
                ->add('lastName', TextType::class, ['label' => 'Nom', 'attr' => ['autocomplete' => 'family-name']])
                ->add('email', EmailType::class, ['label' => 'Adresse email', 'attr' => ['autocomplete' => 'email']]);
        }

        $builder
            ->add('recipientName', TextType::class, ['label' => 'Nom du destinataire', 'attr' => ['autocomplete' => 'name']])
            ->add('line1', TextType::class, ['label' => 'Adresse (rue et numéro)', 'attr' => ['autocomplete' => 'address-line1']])
            ->add('line2', TextType::class, ['label' => 'Complément d\'adresse', 'required' => false, 'attr' => ['autocomplete' => 'address-line2']])
            ->add('postalCode', TextType::class, ['label' => 'Code postal', 'attr' => ['autocomplete' => 'postal-code', 'inputmode' => 'numeric', 'maxlength' => 4]])
            ->add('city', TextType::class, ['label' => 'Ville', 'attr' => ['autocomplete' => 'address-level2']])
            ->add('phone', TelType::class, ['label' => 'Téléphone (facultatif)', 'required' => false, 'attr' => ['autocomplete' => 'tel']])
            ->setDataMapper($this);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => CheckoutData::class,
            'empty_data' => null,
            'include_contact' => true,
            'validation_groups' => static fn (FormInterface $form): array => $form->getConfig()->getOption('include_contact') ? ['Default', 'guest'] : ['Default'],
        ]);
        $resolver->setAllowedTypes('include_contact', 'bool');
    }

    /**
     * @param \Traversable<string, FormInterface<mixed>> $forms
     */
    public function mapDataToForms(mixed $viewData, \Traversable $forms): void
    {
        if (null === $viewData) {
            return;
        }
        if (!$viewData instanceof CheckoutData) {
            throw new UnexpectedTypeException($viewData, CheckoutData::class);
        }

        foreach (iterator_to_array($forms) as $name => $champ) {
            $champ->setData($viewData->{$name});
        }
    }

    /**
     * @param \Traversable<string, FormInterface<mixed>> $forms
     */
    public function mapFormsToData(\Traversable $forms, mixed &$viewData): void
    {
        /** @var array<string, FormInterface<mixed>> $champs */
        $champs = iterator_to_array($forms);
        $texte = static fn (string $nom): string => isset($champs[$nom]) ? trim((string) $champs[$nom]->getData()) : '';
        $facultatif = static fn (string $nom): ?string => '' === ($v = $texte($nom)) ? null : $v;

        $viewData = new CheckoutData(
            email: $texte('email'),
            firstName: $texte('firstName'),
            lastName: $texte('lastName'),
            recipientName: $texte('recipientName'),
            line1: $texte('line1'),
            line2: $facultatif('line2'),
            postalCode: $texte('postalCode'),
            city: $texte('city'),
            phone: $facultatif('phone'),
        );
    }
}
