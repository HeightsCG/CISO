<?php
/**
 * The figures above every Training tab: people, completion, overdue, average
 * score and phishing click rate across the firm's clients. A figure with
 * nothing to measure yet is left out.
 */
class TrainingOverview
{
    /** Array of array(label, value, detail, is_alert), or null until the firm has people. */
    public static function build(int $company_id, string $now)
    {
        $model = new TrainingOverviewModel();
        $people = $model->people($company_id);

        if ($people['people'] === 0) {
            return null;
        }

        $figures = array(
            self::figure('People', number_format($people['people']), 'at '.self::count($people['clients'], 'client', 'clients'))
        );
        $month = $model->latest_month($company_id);

        if ($month !== '') {
            $progress = $model->month_progress($company_id, $month);
            $overdue = $model->overdue_people($company_id, $now);
            $figures[] = self::figure('Training Completed', self::percent($progress['finished'], $progress['sent']), number_format($progress['finished']).' of '.number_format($progress['sent']).' in '.DateTimeImmutable::createFromFormat('!Y-m', $month)->format('F'));
            $figures[] = self::figure('Overdue', number_format($overdue), $overdue === 1 ? 'person past a due date' : 'people past a due date', $overdue > 0);
        }

        $since = (new DateTimeImmutable($now))->modify('-12 months')->format('Y-m-d H:i:s');
        $score = $model->score($company_id, $since);

        if ($score['questions'] > 0) {
            $figures[] = self::figure('Average Score', self::percent($score['correct'], $score['questions']), 'last 12 months');
        }

        $phish = TrainingPhishModel::phish_ready() ? $model->phishing($company_id, $since) : null;

        if ($phish !== null && $phish['delivered'] > 0) {
            $figures[] = self::figure('Phishing Click Rate', self::percent($phish['clicked'], $phish['delivered']), number_format($phish['clicked']).' of '.number_format($phish['delivered']).' in the last 12 months');
        }

        return $figures;
    }

    private static function figure(string $label, string $value, string $detail, bool $is_alert = false): array
    {
        return array(
            'label' => $label,
            'value' => $value,
            'detail' => $detail,
            'is_alert' => $is_alert
        );
    }

    private static function percent(int $part, int $whole): string
    {
        return $whole === 0 ? '0%' : round($part / $whole * 100).'%';
    }

    private static function count(int $number, string $one, string $many): string
    {
        return number_format($number).' '.($number === 1 ? $one : $many);
    }
}
