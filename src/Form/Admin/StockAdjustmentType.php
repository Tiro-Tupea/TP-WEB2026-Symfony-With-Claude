<?php

declare(strict_types=1);

namespace App\Form\Admin;

use App\Dto\Admin\StockAdjustmentData;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\SubmitType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * @extends AbstractType<StockAdjustmentData>
 */
final class StockAdjustmentType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('delta', IntegerType::class, [
                'label' => 'Variation (positive : entrée, négative : sortie)',
                'attr' => ['min' => -10000, 'max' => 10000, 'step' => 1],
            ])
            ->add('submit', SubmitType::class, ['label' => 'Appliquer']);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            // Jeton de session (le jeton `submit` par défaut est sans état).
            'csrf_token_id' => 'admin-stock',
            'data_class' => StockAdjustmentData::class,
            'empty_data' => static fn ($form): StockAdjustmentData => new StockAdjustmentData($form->get('delta')->getData()),
        ]);
    }
}
