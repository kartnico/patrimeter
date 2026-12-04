<?php

declare(strict_types=1);

namespace Patrimeter\Application\Settings;

use Symfony\Component\DependencyInjection\Attribute\AutowireServiceClosure;
use Symfony\Component\DependencyInjection\EnvVarProcessorInterface;

/**
 * `%env(setting:NAME)%`: the value saved in the administration if there is one, otherwise the environment variable
 * NAME. Combines with the other processors: `%env(bool:setting:API_ENABLED)%`, `%env(default::setting:SMTP_HOST)%`.
 * The settings are obtained only when a value is needed, so that the database is never opened while building it.
 */
final class SettingEnvVarProcessor implements EnvVarProcessorInterface
{
    /** @param \Closure(): InstanceSettings $settings */
    public function __construct(
        #[AutowireServiceClosure(InstanceSettings::class)]
        private readonly \Closure $settings,
    ) {}

    #[\Override]
    public function getEnv(string $prefix, string $name, \Closure $getEnv): mixed
    {
        if (isset(InstanceSettings::DEFINITIONS[$name])) {
            $settings = ($this->settings)();
            if ($name === 'SMTP_PASSWORD') {
                return $settings->value($name) ?? '';
            }
            if (InstanceSettings::isMailField($name) && !$settings->smtpEnabled()) {
                return '';
            }
            $override = $settings->override($name);
            if ($override !== null) {
                return $override;
            }
        }

        return $getEnv($name);
    }

    /** @return array<string, string> */
    #[\Override]
    public static function getProvidedTypes(): array
    {
        return ['setting' => 'bool|int|float|string|array'];
    }
}
