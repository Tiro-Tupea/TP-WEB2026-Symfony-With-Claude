# Paiement factice (étape 10)

- **Date** : 2026-12-11 11:31
- **Branche** : features/12-paiment

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus (Opus 5.5) | Constat qu'aucun worker Messenger ne traite la file d'emails ; choix utilisateur « envoi synchrone en dev » ; cadrage, orchestration, fiche, MEMORY, PLAN |
| dev-symfony | sonnet | Passerelle factice, `PaymentProcessor` (verrous, idempotence), `FakePaymentController`, abonné `completed.pay` (stock + email), redirection checkout → paiement, fixtures `paid`/`shipped` — 258 tests verts, parcours réel validé |
| testeur | sonnet | 22 tests (PaymentProcessor, abonné, 3 scénarios, accès) — 283 tests verts |
| auditeur-securite | opus | 0 critique, 0 haute, 3 moyennes, 4 basses, 7 informations |
| dev-symfony | sonnet | Correctifs M1, M3, B1-B4, bandeau M2, tests de non-régression — 305 tests verts |
| verificateur | haiku | Verdict OK |

**Échecs et reprises** : aucun échec d'agent ; constats de l'audit renvoyés à `dev-symfony` et corrigés au premier passage (M2 traité seulement par un bandeau, sandbox voulue).

## Fichier(s) modifié(s)

- `.env` — modifié
- `.env.test` — modifié
- `assets/styles/app.css` — modifié
- `config/packages/csrf.yaml` — modifié
- `config/packages/framework.yaml` — modifié
- `config/packages/messenger.yaml` — modifié
- `config/packages/rate_limiter.yaml` — modifié
- `config/services.yaml` — modifié
- `docs/architecture/decisions/0003-panier-checkout-workflow.md` — modifié
- `src/Controller/CheckoutController.php` — modifié
- `src/Controller/OrderController.php` — modifié
- `src/Dto/CheckoutData.php` — modifié
- `src/Factory/OrderFactory.php` — modifié
- `src/Security/GuestOrderAccess.php` — modifié
- `src/Security/Voter/OrderVoter.php` — modifié
- `src/Service/Checkout/OrderTrackingUrlGenerator.php` — modifié
- `src/Story/AppStory.php` — modifié
- `templates/order/show.html.twig` — modifié
- `tests/Functional/Controller/CheckoutTest.php` — modifié
- `tests/Unit/Dto/CheckoutDataTest.php` — modifié
- `tests/Unit/Security/GuestOrderAccessTest.php` — modifié
- `src/Controller/FakePaymentController.php` — créé
- `src/EventSubscriber/ClearGuestOrderAccessSubscriber.php` — créé
- `src/EventSubscriber/OrderPaidSubscriber.php` — créé
- `src/Payment/FakePaymentGateway.php` — créé
- `src/Payment/PaymentException.php` — créé
- `src/Payment/PaymentGatewayInterface.php` — créé
- `src/Payment/PaymentProcessor.php` — créé
- `src/Payment/PaymentResult.php` — créé
- `templates/emails/order_confirmation.html.twig` — créé
- `templates/emails/order_confirmation.txt.twig` — créé
- `templates/payment/fake.html.twig` — créé
- `tests/Functional/Controller/PaiementTest.php` — créé
- `tests/Integration/EventSubscriber/OrderPaidSubscriberTest.php` — créé
- `tests/Integration/Payment/PaymentProcessorTest.php` — créé
- `.claude/MEMORY.md` — modifié
- `PLAN.md` — modifié
- `documentation-dev/2026-12-11_11-31_Paiement-factice-etape-10.md` — créé

## Résumé des changements

- `PaymentGatewayInterface` (`startPayment(Order): string`) + `FakePaymentGateway` ; `PaymentResult` (succès / échec / abandon) ; `PaymentProcessor`.
- Succès : transaction, verrous `PESSIMISTIC_WRITE` (commande puis produits triés par id), contrôle statut + stock, `apply('pay')` ; double clic sans effet. Échec : aucune transition, flash, retour à la page commande avec bouton « Payer ». Abandon : `cancel`.
- `OrderPaidSubscriber` sur `workflow.order_process.completed.pay` : décrément du stock et email de confirmation (HTML + texte, lien de suivi signé pour un invité), visible dans Mailpit.
- Emails routés en `sync` en dev/test (choix utilisateur), `MAILER_DSN=null://null` en test.
- Correctifs d'audit : `trusted_hosts` (`TRUSTED_HOSTS`), `DEFAULT_URI` avec le port 8000, attribut `ORDER_PAY` (l'admin ne paie ni n'annule pour un client), limiteur de checkout par email (3/h), noms restreints, accès invité vidé à la connexion, lien de suivi ramené à 7 jours, bandeau « Mode démonstration », commentaire sur l'envoi synchrone dans `messenger.yaml`.
- Fixtures : commandes payées (client et invité) et expédiée, via le workflow.

## Raison

Étape 10 du PLAN (CLAUDE.md §4.3-4.4) ; durcissement suite à l'audit de sécurité.

## Vérification

`verificateur` : **OK** — lints OK (Twig 17, YAML 33) ; PHPUnit 305 tests, 1059 assertions, 3 skips `/admin` connus ; `workflow:dump` valide ; `migrations:diff` « No changes detected » ; `schema:validate` OK ; fixtures OK avec emails de confirmation dans Mailpit ; Host étranger → 400 ; contrôles statiques (strict_types, float, setStatus, setMarking, fetch) OK.

## Mémoire

`.claude/MEMORY.md` : « Point de reprise », « À faire », « Décisions » (étape 10), « Points ouverts » (constats d'audit restants, préproduction).

## Message de commit proposé

```
feat: paiement factice, stock et email sur pay, durcissement après audit (étape 10)
```
