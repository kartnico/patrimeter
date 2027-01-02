<?php

declare(strict_types=1);

namespace Patrimeter\Subscription;

use Patrimeter\Application\Settings\InstanceSettings;
use Patrimeter\Domain\Money;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\Translation\TranslatableInterface;

use function Symfony\Component\Translation\t;

/**
 * Subscription mode of the instance (/admin/reglages/abonnement): users pay the administrator, on Stripe, to
 * use it. Off by default. It runs once switched on with a Stripe key, a price and, as soon as the Stripe key is a live
 * one, an activation key for the address of the instance (ActivationKey); with a Stripe test key, the whole mode can be
 * tried for free.
 */
final class SubscriptionMode
{
    /** Group of its settings (InstanceSettings). */
    public const string SETTINGS = 'subscription';

    /** Where an activation key is sold, by language of the interface. */
    public const array KEY_SHOP = ['fr' => 'https://patrimeter.fr/activation.html', 'en' => 'https://patrimeter.fr/en/activation.html'];

    private const string DASHBOARD = 'https://dashboard.stripe.com/';
    private const string STRIPE_KEY = '/\A[sr]k_(test|live)_[A-Za-z0-9_]{8,250}\z/';

    public function __construct(
        private readonly InstanceSettings $settings,
        #[Autowire(param: 'app.subscription.public_key')]
        private readonly string $publicKey,
        #[Autowire('%env(DEFAULT_URI)%')]
        private readonly string $siteUri,
    ) {}

    /** The users pay: every check of the mode starts here. */
    public function isActive(): bool
    {
        return $this->isRequested() && $this->problem() === null;
    }

    public function isRequested(): bool
    {
        return filter_var($this->settings->value('SUBSCRIPTION_ENABLED'), FILTER_VALIDATE_BOOL);
    }

    /** For the administrator: "off", "incomplete" (on, but something is missing), "test" or "live". */
    public function state(): string
    {
        return match (true) {
            !$this->isRequested() => 'off',
            $this->problem() !== null => 'incomplete',
            default => $this->isTest() ? 'test' : 'live',
        };
    }

    /** What the administrator still has to set for the mode to run, or null. */
    public function problem(): ?TranslatableInterface
    {
        $key = $this->activationKey();

        return match (true) {
            !$this->isStripeKeyValid() => t('Saisissez la clé secrète de votre compte Stripe : elle commence par rk_ ou sk_.'),
            $this->prices() === [] => t('Fixez un prix par mois, par an, ou les deux.'),
            $this->isTest() => null,
            $this->value('SUBSCRIPTION_KEY') === '' => t('Saisissez votre clé d\'activation : une clé Stripe de production en demande une.'),
            $key === null => t('Cette clé d\'activation n\'est pas valable : recopiez-la en entier.'),
            !$key->covers($this->host()) => t('Cette clé d\'activation est faite pour %domain%, pas pour %host% (DEFAULT_URI).', ['%domain%' => $key->domain, '%host%' => $this->host()]),
            default => null,
        };
    }

    public function isStripeKeyValid(): bool
    {
        return preg_match(self::STRIPE_KEY, $this->stripeKey()) === 1;
    }

    /** Stripe test key: nothing is really paid. */
    public function isTest(): bool
    {
        return preg_match(self::STRIPE_KEY, $this->stripeKey(), $match) === 1 && $match[1] === 'test';
    }

    public function stripeKey(): string
    {
        return $this->value('STRIPE_SECRET_KEY');
    }

    public function activationKey(): ?ActivationKey
    {
        return ActivationKey::read($this->value('SUBSCRIPTION_KEY'), $this->publicKey);
    }

    /**
     * Stripe collects the payments in its own name (Managed Payments, « Sold through Link »): VAT, disputes and refunds are
     * then its business. The administrator remains the seller, with their terms, their identity and their mediator.
     */
    public function isManaged(): bool
    {
        return filter_var($this->value('STRIPE_MANAGED_PAYMENTS'), FILTER_VALIDATE_BOOL);
    }

    /** Address of the instance (DEFAULT_URI), without scheme nor port: the one an activation key is made for. */
    public function host(): string
    {
        return strtolower((string) parse_url($this->siteUri, PHP_URL_HOST));
    }

    /** Price of a period, in cents, or null if it is not on sale. */
    public function price(Period $period): ?int
    {
        $typed = $this->value($period === Period::Month ? 'SUBSCRIPTION_PRICE_MONTH' : 'SUBSCRIPTION_PRICE_YEAR');
        try {
            $cents = Money::parse($typed);
        } catch (\InvalidArgumentException) {
            return null;
        }

        return $cents > 0 ? $cents : null;
    }

    /** @return array<string, int> price in cents of each period on sale, by its value */
    public function prices(): array
    {
        $prices = [];
        foreach (Period::cases() as $period) {
            $price = $this->price($period);
            if ($price !== null) {
                $prices[$period->value] = $price;
            }
        }

        return $prices;
    }

    /**
     * What a year on sale comes to by month, in cents, and how much less that is than the monthly price, in percent; null if
     * it is not less, or if only one of them is on sale.
     *
     * @return array{month: int, percent: int}|null
     */
    public function yearlySaving(): ?array
    {
        $year = $this->price(Period::Year) ?? 0;
        $months = 12 * ($this->price(Period::Month) ?? 0);

        return $year === 0 || $months <= $year ? null : ['month' => intdiv($year + 6, 12), 'percent' => intdiv(100 * ($months - $year), $months)];
    }

    public function trialDays(): int
    {
        return (int) $this->value('SUBSCRIPTION_TRIAL_DAYS');
    }

    /** Address of the administrator's terms of sale, or null. */
    public function termsUrl(): ?string
    {
        $url = $this->value('SUBSCRIPTION_TERMS_URL');

        return $url === '' ? null : $url;
    }

    /**
     * Whole text of the terms of sale, in this language or else in the other one; null if the administrator has given none.
     *
     * @return array{text: string, locale: string}|null
     */
    public function terms(string $locale): ?array
    {
        $texts = ['fr' => $this->value('SUBSCRIPTION_TERMS'), 'en' => $this->value('SUBSCRIPTION_TERMS_EN')];
        foreach ($locale === 'en' ? ['en', 'fr'] : ['fr', 'en'] as $language) {
            if ($texts[$language] !== '') {
                return ['text' => $texts[$language], 'locale' => $language];
            }
        }

        return null;
    }

    public function hasTerms(): bool
    {
        return $this->termsUrl() !== null || $this->terms('fr') !== null;
    }

    /** Page of a customer on the site of Stripe, for the administrator. */
    public function customerUrl(string $customer): string
    {
        return self::DASHBOARD . ($this->isTest() ? 'test/' : '') . 'customers/' . rawurlencode($customer);
    }

    private function value(string $name): string
    {
        return trim($this->settings->value($name) ?? '');
    }
}
