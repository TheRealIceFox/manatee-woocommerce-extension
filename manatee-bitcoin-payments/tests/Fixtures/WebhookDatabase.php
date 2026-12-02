<?php

declare(strict_types=1);

/** Database double; integration tests also exercise named locks on real connections. */
final class ManateeTestWebhookDatabase
{
    public string $prefix = 'wp_';
    public array $locks = [];
    public bool $fail = false;
    public $onAcquire = null;

    public function prepare(string $sql, string $name): string
    {
        return str_replace('%s', "'" . $name . "'", $sql);
    }

    public function get_var(string $sql): ?string
    {
        preg_match("/'([^']+)'/", $sql, $matches);
        $name = $matches[1];
        if (str_contains($sql, 'RELEASE_LOCK')) {
            unset($this->locks[$name]);
            return '1';
        }
        if ($this->onAcquire !== null) {
            ($this->onAcquire)();
        }
        if ($this->fail) {
            return null;
        }
        if (isset($this->locks[$name])) {
            return '0';
        }
        $this->locks[$name] = true;
        return '1';
    }
}
