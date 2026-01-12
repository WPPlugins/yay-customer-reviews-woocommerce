<?php

namespace YayRev\Support;

use YayRev\Plugin;

defined('ABSPATH') || exit;

/**
 * Runtime Health Check
 *
 * Verifies all registered services can be instantiated without errors.
 * Useful for detecting missing premium dependencies in free builds.
 */
class HealthCheck
{
    /**
     * Run health check on all container bindings
     *
     * @return array{status: string, services: array, errors: array, premium_available: bool}
     */
    public static function check(): array
    {
        $container = Plugin::get_instance()->container();
        $bindings = $container->getBindings();

        $results = [
            'status' => 'healthy',
            'services' => [],
            'errors' => [],
            'premium_available' => self::isPremiumAvailable(),
            'timestamp' => current_time('mysql'),
        ];

        foreach ($bindings as $abstract => $concrete) {
            $serviceName = self::getShortName($abstract);

            try {
                $instance = $container->get($abstract);
                $results['services'][$serviceName] = [
                    'status' => 'ok',
                    'class' => get_class($instance),
                ];
            } catch (\Throwable $e) {
                $results['services'][$serviceName] = [
                    'status' => 'error',
                    'error' => $e->getMessage(),
                ];
                $results['errors'][] = [
                    'service' => $serviceName,
                    'message' => $e->getMessage(),
                    'file' => $e->getFile(),
                    'line' => $e->getLine(),
                ];
            }
        }

        if (count($results['errors']) > 0) {
            $results['status'] = 'unhealthy';
        }

        return $results;
    }

    /**
     * Quick health check - just returns status
     *
     * @return array{status: string, error_count: int, premium_available: bool}
     */
    public static function quickCheck(): array
    {
        $full = self::check();

        return [
            'status' => $full['status'],
            'error_count' => count($full['errors']),
            'premium_available' => $full['premium_available'],
        ];
    }

    /**
     * Check if premium features are available
     */
    public static function isPremiumAvailable(): bool
    {
        // Check for existence of Premium namespace
        return is_dir(YAYREV_PLUGIN_DIR . 'src/Premium');
    }

    /**
     * Get list of expected premium services
     */
    public static function getPremiumServices(): array
    {
        return [
            'RewardService',
            'RewardHooks',
            'RewardRepository',
            'RewardController',
            'AISummaryService',
            'AISummaryHooks',
            'AISummaryController',
            // Add more as needed
        ];
    }

    /**
     * Check which premium services are available
     */
    public static function checkPremiumServices(): array
    {
        $services = self::getPremiumServices();
        $result = [];

        foreach ($services as $service) {
            $className = "YayRev\\Premium\\Services\\{$service}";
            $altClassName = "YayRev\\Premium\\Hooks\\{$service}";

            $result[$service] = class_exists($className) || class_exists($altClassName);
        }

        return $result;
    }

    /**
     * Get short class name from fully qualified name
     */
    private static function getShortName(string $fqn): string
    {
        $parts = explode('\\', $fqn);
        return end($parts);
    }
}
