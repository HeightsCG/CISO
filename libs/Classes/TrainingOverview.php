<?php
/**
 * The panel above the Programs and Modules tabs: how each client is doing
 * with the latest month of training sent.
 */
class TrainingOverview
{
    /** Null until training has been sent. */
    public static function build(int $company_id, string $now)
    {
        $sends = new TrainingSendsModel();
        $month = $sends->latest_month($company_id);
        $clients = array();

        if ($month === '') {
            return null;
        }

        foreach ($sends->client_progress($company_id, $month, $now) as $row) {
            $sent = (int) $row['sent'];
            $finished = (int) $row['finished'];
            $missed = (int) $row['missed'];
            $watched = (int) $row['watched'];
            $clients[] = array(
                'id' => (int) $row['id'],
                'name' => (string) $row['company_name'],
                'sent' => $sent,
                'finished' => $finished,
                'missed' => $missed,
                'segments' => array_filter(array(
                    'Finished' => $finished,
                    'Watched, Questions Left' => $watched,
                    'Not Started' => $sent - $finished - $missed - $watched,
                    'Missed' => $missed
                ))
            );
        }

        return array(
            'headline' => self::headline($clients, $month),
            'clients' => $clients
        );
    }

    private static function headline(array $clients, string $month): string
    {
        return number_format(array_sum(array_column($clients, 'finished'))).' of '.number_format(array_sum(array_column($clients, 'sent'))).' people finished '.DateTimeImmutable::createFromFormat('!Y-m', $month)->format('F')."\u{2019}s training";
    }
}
