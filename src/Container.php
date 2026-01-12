<?php
namespace YayRev;

defined('ABSPATH') || exit;

/**
 * Lightweight Dependency Injection Container
 */
class Container {
    private static ?Container $instance = null;
    private array $bindings = [];
    private array $instances = [];

    public static function get_instance(): Container {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {}

    /**
     * Bind abstract to concrete
     */
    public function bind(string $abstract, callable $concrete): void {
        $this->bindings[$abstract] = $concrete;
    }

    /**
     * Bind singleton
     */
    public function singleton(string $abstract, callable $concrete): void {
        $this->bind($abstract, function ($container) use ($abstract, $concrete) {
            if (!isset($this->instances[$abstract])) {
                $this->instances[$abstract] = $concrete($container);
            }
            return $this->instances[$abstract];
        });
    }

    /**
     * Resolve binding
     */
    public function get(string $abstract) {
        if (isset($this->bindings[$abstract])) {
            return $this->bindings[$abstract]($this);
        }

        if (class_exists($abstract)) {
            return $this->build($abstract);
        }

        throw new \Exception("No binding found for {$abstract}");
    }

    /**
     * Auto-resolve with constructor injection
     */
    private function build(string $class) {
        $reflector = new \ReflectionClass($class);

        if (!$reflector->isInstantiable()) {
            throw new \Exception("Class {$class} is not instantiable");
        }

        $constructor = $reflector->getConstructor();

        if ($constructor === null) {
            return new $class();
        }

        $dependencies = [];
        foreach ($constructor->getParameters() as $param) {
            $type = $param->getType();
            if ($type && !$type->isBuiltin()) {
                $dependencies[] = $this->get($type->getName());
            } elseif ($param->isDefaultValueAvailable()) {
                $dependencies[] = $param->getDefaultValue();
            } else {
                throw new \Exception("Cannot resolve parameter {$param->getName()} in {$class}");
            }
        }

        return $reflector->newInstanceArgs($dependencies);
    }

    /**
     * Static helper
     */
    public static function make(string $abstract) {
        return self::get_instance()->get($abstract);
    }

    /**
     * Check if binding exists
     */
    public function has(string $abstract): bool {
        return isset(self::get_instance()->bindings[$abstract]);
    }

    /**
     * Get all bindings (for health check)
     */
    public function getBindings(): array {
        return $this->bindings;
    }
}
