<?php

namespace Database\Seeders\Concerns;

/**
 * Stops seeders doing damage on the live server.
 *
 * db:seed on production already asks "Are you sure?", but `--force` skips that
 * and is the flag people reach for. Demo seeders once put 50 fake, approved
 * consultants with a shared password into the public directory; these checks
 * make that, and quieter overwrites of admin-edited data, impossible by
 * accident.
 *
 * The opt-in is read with getenv(), not env(): production caches its config,
 * and env() returns null outside config files once it is cached.
 */
trait GuardsProduction
{
    /** For fake or demo data: never on production. Returns true when it stopped. */
    protected function refuseOnProduction(): bool
    {
        if (!app()->environment('production')) {
            return false;
        }

        $this->command?->error(class_basename(static::class) . ' creates demo data and never runs in production.');

        return true;
    }

    /**
     * For reference data that overwrites what admins may have edited (plans,
     * email templates, site pages): production needs SEED_IN_PRODUCTION=1 on
     * the command line. Returns true when it stopped.
     */
    protected function requireProductionOptIn(): bool
    {
        if (!app()->environment('production') || getenv('SEED_IN_PRODUCTION') === '1') {
            return false;
        }

        $class = class_basename(static::class);
        $this->command?->error("{$class} overwrites data admins may have edited. Not run.");
        $this->command?->line("To run it on production on purpose: SEED_IN_PRODUCTION=1 php artisan db:seed --class={$class} --force");

        return true;
    }
}
