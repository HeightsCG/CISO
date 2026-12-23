<?php
/**
 * Keeps a client's people in step with its Microsoft 365 or Google Workspace
 * directory. A sync reads the whole directory first; if any read fails,
 * nothing changes and the connection shows the error. Then:
 *   - an enabled member with a usable email who is not on the list is added
 *     (or a person already on the list with that email is linked);
 *   - a linked person whose name or email changed is updated;
 *   - a person removed earlier who is back is made live again;
 *   - a linked person who is gone, disabled, a guest or a service account is
 *     removed. People added by hand or by CSV are never removed by a sync.
 * A read that returns nobody removes nobody. People are matched by their
 * permanent directory id, and by email only when first linked.
 */
class TrainingDirectorySync
{
    private $directory;

    private $clients;

    private $factory;

    /** $factory(connection row, TrainingDirectoryModel) returns a TrainingDirectoryProvider; the default reads app.ini. */
    public function __construct(?callable $factory = null)
    {
        $this->directory = new TrainingDirectoryModel();
        $this->clients = new TrainingClientsModel();
        $this->factory = $factory ?? self::default_factory(new TrainingDirectoryCurl());
    }

    /** This site's app ID and secret at Microsoft or Google, from app.ini. */
    public static function credentials(string $provider): array
    {
        $global = Main::get_config()['global'] ?? array();
        $prefix = $provider === 'Microsoft' ? 'training_ms_' : 'training_google_';

        return array(
            trim((string) ($global[$prefix.'client_id'] ?? '')),
            trim((string) ($global[$prefix.'client_secret'] ?? ''))
        );
    }

    public static function configured(string $provider): bool
    {
        list($id, $secret) = self::credentials($provider);

        return $id !== '' && $secret !== '';
    }

    public static function sign_in_url(string $provider, string $state): string
    {
        $id = self::credentials($provider)[0];

        return $provider === 'Microsoft'
            ? TrainingDirectoryMicrosoft::sign_in_url($id, $state, self::redirect_uri())
            : TrainingDirectoryGoogle::sign_in_url($id, $state, self::redirect_uri());
    }

    /** The address both sign-ins come back to (registered on the Microsoft and Google apps). */
    public static function redirect_uri(): string
    {
        return Main::get_base_domain().'/training/directory';
    }

    public static function default_factory(TrainingDirectoryTransport $transport): callable
    {
        return function (array $connection, TrainingDirectoryModel $model) use ($transport) {
            list($token, $expires) = $model->cached_token($connection);

            $name = (string) $connection['provider'];
            list($client_id, $secret) = self::credentials($name);

            if ($client_id === '' || $secret === '') {
                throw new TrainingDirectoryError($name.' is not set up for this site.');
            }

            $refresh = (string) ($connection['refresh_token'] ?? '');

            return $name === 'Microsoft'
                ? new TrainingDirectoryMicrosoft($transport, $client_id, $secret, $refresh, $token, $expires)
                : new TrainingDirectoryGoogle($transport, $client_id, $secret, $refresh, $token, $expires);
        };
    }

    private static function safe_message(Throwable $e): string
    {
        if ($e instanceof TrainingDirectoryError) {
            return $e->getMessage();
        }

        error_log('[training-directory] '.get_class($e).' at '.basename($e->getFile()).':'.$e->getLine());

        return 'The directory could not be read.';
    }

    /** Finishes a sign-in that came back with $code, then reads the directory. Returns array(ok, message). */
    public function sign_in(int $company_id, array $connection, string $code, int $by): array
    {
        $id = (int) $connection['id'];

        try {
            $provider = ($this->factory)($connection, $this->directory);
            list($tenant, $domain, $email) = $provider->sign_in($code, self::redirect_uri());

            if (TrainingDirectoryModel::consented($connection) && $connection['consented_tenant'] !== $tenant) {
                return array(false, 'That account belongs to a different organization. Nothing was changed.');
            }

            $this->directory->record_sign_in($company_id, $id, $tenant, $domain, $email, $provider->refresh_token(), $by);
            $this->keep_token($company_id, $id, $provider);
        } catch (Throwable $e) {
            return array(false, self::safe_message($e));
        }

        list($ok, $message) = $this->run($company_id, $id, $by);

        return array($ok, $message);
    }

    /** Reads the directory and applies the changes. Returns array(ok, message, summary). */
    public function run(int $company_id, int $connection_id, int $by): array
    {
        $connection = $this->directory->get_connection($connection_id, $company_id);

        if ($connection === null) {
            return array(false, 'Connection not found.', array());
        }

        if (!TrainingDirectoryModel::consented($connection)) {
            return array(false, 'This client is not connected.', array());
        }

        if (!$this->directory->acquire_sync_lock($connection_id)) {
            return array(false, 'A sync is already running for this client. Try again in a moment.', array());
        }

        $provider = null;

        try {
            try {
                $provider = ($this->factory)($connection, $this->directory);
                if (!$provider instanceof TrainingDirectoryProvider) {
                    throw new TrainingDirectoryError('The directory reader could not be started.');
                }
                $users = $provider->users();
            } catch (Throwable $e) {
                $message = self::safe_message($e);
                $this->keep_token($company_id, $connection_id, $provider);
                $this->directory->set_state($company_id, $connection_id, 'Error', $message, false);

                return array(false, $message, array());
            }

            $this->keep_token($company_id, $connection_id, $provider);
            $summary = $this->apply($company_id, $connection, $users, $by);
            $this->directory->set_state($company_id, $connection_id, 'Connected', '', true);

            return array(true, self::describe($summary), $summary);
        } finally {
            $this->directory->release_sync_lock($connection_id);
        }
    }

    private function keep_token(int $company_id, int $connection_id, $provider): void
    {
        if (!$provider instanceof TrainingDirectoryProvider) {
            return;
        }

        $fresh = $provider->fresh_token();

        if ($fresh !== null) {
            $this->directory->store_token($company_id, $connection_id, $fresh[0], $fresh[1], $provider->refresh_token());
        }
    }

    public static function describe(array $summary): string
    {
        $parts = array();

        foreach (array('added', 'updated', 'removed') as $key) {
            if (!empty($summary[$key])) {
                $parts[] = $summary[$key].' '.$key;
            }
        }

        return count($parts) === 0 ? 'Directory synced. No changes.' : 'Directory synced: '.implode(', ', $parts).'.';
    }

    private static function eligible(array $user): bool
    {
        return $user['enabled'] && !$user['guest'] && !$user['service']
            && $user['email'] !== '' && filter_var($user['email'], FILTER_VALIDATE_EMAIL) !== false;
    }

    private static function name_of(array $user): string
    {
        $name = trim(preg_replace('/\s+/', ' ', $user['first_name'].' '.$user['last_name']));

        return mb_substr($name === '' ? $user['email'] : $name, 0, 250);
    }

    private function apply(int $company_id, array $connection, array $users, int $by): array
    {
        $client_id = (int) $connection['client_id'];
        $connection_id = (int) $connection['id'];
        $source = (string) $connection['provider'];
        $summary = array(
            'added' => 0,
            'updated' => 0,
            'removed' => 0
        );
        $seen = array();

        foreach ($users as $user) {
            if (!self::eligible($user)) {
                continue;
            }

            $id = (string) $user['id'];
            $email = mb_substr(strtolower($user['email']), 0, 255);
            $name = self::name_of($user);
            $seen[$id] = true;
            $person = $this->clients->person_by_directory_id($company_id, $client_id, $id);

            if ($person === null) {
                $person = $this->clients->person_by_email($company_id, $client_id, $email);
            }

            if ($person === null) {
                $this->clients->add_person($company_id, $client_id, $name, $email, $source, $connection_id, $id, $by);
                $summary['added']++;
                continue;
            }

            $other = $this->clients->person_by_email($company_id, $client_id, $email);

            if ($other !== null && (int) $other['id'] !== (int) $person['id']) {
                $email = (string) $person['email'];
            }

            $changed = $person['removed_at'] !== null
                || (string) $person['person_name'] !== $name
                || (string) $person['email'] !== $email
                || (int) $person['directory_connection_id'] !== $connection_id
                || (string) $person['directory_id'] !== $id;

            if ($changed) {
                $this->clients->update_person($company_id, (int) $person['id'], $name, $email, $source, $connection_id, $id);
                $summary[$person['removed_at'] !== null ? 'added' : 'updated']++;
            }
        }

        if (count($seen) === 0) {
            return $summary;
        }

        foreach ($this->clients->directory_people($company_id, $connection_id) as $person) {
            if ($person['removed_at'] === null && !isset($seen[(string) $person['directory_id']])) {
                $this->clients->remove_person($company_id, (int) $person['id']);
                $summary['removed']++;
            }
        }

        return $summary;
    }
}
