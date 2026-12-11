<?php

declare(strict_types=1);

namespace App\Service\Admin;

use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Uid\Uuid;

/**
 * Empêche un administrateur de se retirer son propre rôle ou de supprimer son compte,
 * et garantit qu'il reste toujours au moins un administrateur (règle évaluée sous verrou).
 */
final class AdminUserGuard
{
    public function __construct(private readonly EntityManagerInterface $em)
    {
    }

    /**
     * @throws \DomainException si la modification retire le rôle administrateur à l'acteur lui-même
     */
    public function assertCanUpdate(User $edited, ?User $actor): void
    {
        if (null !== $actor && $edited->getId()->equals($actor->getId()) && !\in_array('ROLE_ADMIN', $edited->getRoles(), true)) {
            throw new \DomainException('Vous ne pouvez pas retirer votre propre rôle d\'administrateur.');
        }
    }

    public function isSelf(User $edited, ?User $actor): bool
    {
        return null !== $actor && $edited->getId()->equals($actor->getId());
    }

    /**
     * Refuse le retrait du rôle (ou la suppression) du dernier administrateur.
     *
     * À appeler DANS la transaction qui modifie ou supprime le compte : les lignes des administrateurs sont
     * verrouillées (`SELECT … FOR UPDATE`), ce qui sérialise deux rétrogradations/suppressions concurrentes
     * (sans verrou, deux admins pourraient se retirer mutuellement le rôle et ne laisser personne).
     *
     * @param bool $stillAdmin vrai si le compte reste administrateur après l'opération (mise à jour sans retrait du rôle)
     *
     * @throws \DomainException si l'opération supprimerait le dernier administrateur
     */
    public function assertAdminRemains(User $edited, bool $stillAdmin): void
    {
        if ($stillAdmin) {
            return;
        }

        $adminIds = $this->lockedAdminIds();
        $editedId = $edited->getId()->toRfc4122();
        if (!\in_array($editedId, $adminIds, true)) {
            return; // n'était pas administrateur en base : rien à protéger
        }

        if (\count(array_diff($adminIds, [$editedId])) < 1) {
            throw new \DomainException('Il doit rester au moins un administrateur : opération refusée.');
        }
    }

    /**
     * Indique (sans verrou, pour un message d'erreur anticipé) si ce compte est le dernier administrateur.
     */
    public function isLastAdmin(User $edited): bool
    {
        $adminIds = $this->adminIds(false);
        $editedId = $edited->getId()->toRfc4122();

        return \in_array($editedId, $adminIds, true) && 1 === \count($adminIds);
    }

    /**
     * @return list<string> UUID RFC 4122 des administrateurs, lignes verrouillées
     */
    private function lockedAdminIds(): array
    {
        return $this->adminIds(true);
    }

    /**
     * Lecture en SQL natif : filtre exact sur le tableau JSON (pas de `LIKE` sur le texte).
     *
     * @return list<string>
     */
    private function adminIds(bool $lock): array
    {
        $sql = 'SELECT id FROM `user` WHERE JSON_CONTAINS(roles, :role)'.($lock ? ' FOR UPDATE' : '');
        $rows = $this->em->getConnection()->fetchFirstColumn($sql, ['role' => '"ROLE_ADMIN"']);

        // La colonne est BINARY(16) : conversion en RFC 4122 pour comparer avec `User::getId()`.
        return array_map(static fn (mixed $id): string => Uuid::fromBinary((string) $id)->toRfc4122(), $rows);
    }
}
