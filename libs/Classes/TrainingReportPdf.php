<?php
use Dompdf\Dompdf;
use Dompdf\Options;

/**
 * Training reports as a branded PDF: the all-clients comparison, or one
 * client's stats, monthly trend and employee results. Built from the same
 * TrainingReports figures the screen shows, so the numbers match. Rates with
 * no eligible records say why instead of showing 0%. The monthly table lists
 * only months with training or phishing; the CSV keeps every month.
 */
class TrainingReportPdf
{
    public static function summary(array $summary, array $scope, array $company, string $now): string
    {
        $head = self::head($scope, $company, $now);
        $stats = self::stat_grid(TrainingReports::figures($summary['firm']));

        $body = '<table class="grid"><thead><tr>'
            .'<th>Client</th><th class="n">Employees</th><th class="n">Completion</th><th class="n">Pass rate</th>'
            .'<th class="n">Avg score</th><th class="n">Overdue</th><th class="n">Phishing clicks</th></tr></thead><tbody>';

        foreach ($summary['clients'] as $c) {
            $body .= '<tr><td>'.self::e($c['client_name']).'</td>'
                .'<td class="n">'.number_format((int) $c['people']).'</td>'
                .'<td class="n">'.self::rate($c['completion_rate']).'</td>'
                .'<td class="n">'.self::result($c['pass_rate'], $c['sent'], $c['finished']).'</td>'
                .'<td class="n">'.self::result($c['avg_score'], $c['sent'], $c['finished']).'</td>'
                .'<td class="n">'.number_format((int) $c['overdue_people']).'</td>'
                .'<td class="n">'.self::rate($c['phish_click_rate']).'</td></tr>';
        }

        $body .= '</tbody></table>';

        return self::document($company, $head.$stats.$body);
    }

    public static function client(array $view, array $scope, array $company, string $now): string
    {
        $head = self::head($scope, $company, $now);
        $stats = self::stat_grid(TrainingReports::figures($view['stats']));

        $months = array_filter($view['trend'], function ($t) {
            return $t['sent'] > 0 || $t['phish_delivered'] > 0;
        });
        $trend = '<div class="section">Monthly trend</div><table class="grid"><thead><tr>'
            .'<th>Month</th><th class="n">Sent</th><th class="n">Completion</th><th class="n">Pass rate</th>'
            .'<th class="n">Avg score</th><th class="n">Overdue</th><th class="n">Phishing clicks</th></tr></thead><tbody>';

        foreach ($months as $t) {
            $trend .= '<tr><td>'.self::e($t['label']).'</td>'
                .'<td class="n">'.number_format((int) $t['sent']).'</td>'
                .'<td class="n">'.self::rate($t['completion_rate']).'</td>'
                .'<td class="n">'.self::result($t['pass_rate'], $t['sent'], $t['finished']).'</td>'
                .'<td class="n">'.self::result($t['avg_score'], $t['sent'], $t['finished']).'</td>'
                .'<td class="n">'.($t['overdue_people'] === null ? 'No activity' : number_format((int) $t['overdue_people'])).'</td>'
                .'<td class="n">'.self::rate($t['phish_click_rate']).'</td></tr>';
        }

        $trend = $months === array() ? '' : $trend.'</tbody></table>';

        $emp = '<div class="section'.(count($months) + count($scope) > 10 ? ' fresh' : '').'">Employees</div><table class="grid"><thead><tr>'
            .'<th>Employee</th><th class="n">Assigned</th><th class="n">Completed</th><th>Assessment</th><th class="n">Avg score</th>'
            .'<th class="n">Overdue</th><th>Last completed</th><th class="n">Phishing clicks</th></tr></thead><tbody>';

        foreach ($view['employees'] as $x) {
            $emp .= '<tr><td>'.self::e($x['person_name']).'</td>'
                .'<td class="n">'.number_format((int) $x['assigned']).'</td>'
                .'<td class="n">'.number_format((int) $x['finished']).'</td>'
                .'<td>'.self::e(TrainingReports::show_assessment((int) $x['assessed'], (int) $x['passed'], (int) $x['assigned'], (int) $x['finished'])).'</td>'
                .'<td class="n">'.($x['avg_score'] === null ? '' : $x['avg_score'].'%').'</td>'
                .'<td class="n">'.number_format((int) $x['overdue']).'</td>'
                .'<td>'.self::e($x['last_finished']).'</td>'
                .'<td class="n">'.number_format((int) $x['phish_clicked']).' / '.number_format((int) $x['phish_delivered']).'</td></tr>';
        }

        $emp .= '</tbody></table>';

        return self::document($company, $head.$stats.$trend.$emp);
    }

    private static function head(array $scope, array $company, string $now): string
    {
        $firm = $company === array() ? '' : self::e(ReportRenderer::plain($company['company_name'] ?? ''));
        $logo = $company === array() ? null : ReportRenderer::logo($company);
        $brand = $company === array() ? '#1d2733' : ReportRenderer::brand($company);
        $lines = '';

        foreach (array_slice($scope, 1) as $line) {
            $lines .= '<div class="period">'.self::e($line[0] === 'Period' ? $line[1] : $line[0].': '.$line[1]).'</div>';
        }

        $mark = $logo === null
            ? '<span class="firm" style="color:'.$brand.'">'.$firm.'</span>'
            : '<img class="logo" src="data:'.$logo['type'].';base64,'.base64_encode($logo['bytes']).'" alt="">';

        return '<table class="hd"><tr>'
            .'<td>'.$mark.'</td>'
            .'<td class="r"><div class="title" style="color:'.$brand.'">'.self::e('Training Report: '.$scope[0][1]).'</div>'
            .$lines
            .'<div class="generated">Generated '.self::e(date('M j, Y', strtotime($now))).'</div></td>'
            .'</tr></table><div class="rule" style="background:'.$brand.'"></div>';
    }

    private static function stat_grid(array $cells): string
    {
        $html = '<table class="stats"><tr>';
        $i = 0;

        foreach ($cells as $cell) {
            if ($i > 0 && $i % 3 === 0) {
                $html .= '</tr><tr>';
            }

            $html .= '<td><div class="k">'.self::e($cell[0]).'</div><div class="v">'.self::e($cell[1]).'</div></td>';
            $i++;
        }

        $html .= '</tr></table>';

        return $html;
    }

    private static function rate($rate): string
    {
        return TrainingReports::show_rate($rate);
    }

    private static function result($rate, int $sent, int $finished): string
    {
        return TrainingReports::show_result($rate, $sent, $finished);
    }

    private static function e($value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
    }

    private static function document(array $company, string $inner): string
    {
        $fonts = Main::lib_path().'/Fonts';
        $accent = $company === array() ? '#2563eb' : ReportRenderer::accent($company);
        $css = '@font-face{font-family:"Sans";font-weight:normal;src:url("file://'.$fonts.'/source-sans-3-400-normal.ttf")}'
            .'@font-face{font-family:"Sans";font-weight:bold;src:url("file://'.$fonts.'/source-sans-3-600-normal.ttf")}'
            .'@page{margin:46pt 46pt 54pt 46pt}'
            .'body{font-family:"Sans";font-size:9pt;color:#1d2733}'
            .'table{width:100%;border-collapse:collapse}'
            .'.hd td{vertical-align:top}'
            .'.logo{height:40pt}'
            .'.firm{font-weight:bold;font-size:16pt}'
            .'.r{text-align:right}'
            .'.title{font-weight:bold;font-size:17pt;line-height:1.1}'
            .'.period{font-size:9.5pt;color:#55636f;margin-top:4pt}'
            .'.generated{font-size:8pt;color:#8a97a3;margin-top:2pt}'
            .'.rule{height:2.5pt;margin:12pt 0 18pt 0}'
            .'.stats{margin-bottom:8pt}'
            .'.stats td{width:33%;padding:0 10pt 14pt 0;vertical-align:top}'
            .'.stats .k{font-size:7.5pt;font-weight:bold;letter-spacing:0.8pt;text-transform:uppercase;color:#7a8794}'
            .'.stats .v{font-size:13pt;font-weight:bold;margin-top:2pt}'
            .'.section{font-size:10pt;font-weight:bold;margin:16pt 0 6pt 0;color:'.$accent.'}'
            .'.fresh{page-break-before:always;margin-top:0}'
            .'.grid th{font-size:7.5pt;font-weight:bold;letter-spacing:0.6pt;text-transform:uppercase;color:#7a8794;text-align:left;padding:0 6pt 5pt 6pt;border-bottom:1pt solid #c9d2db}'
            .'.grid td{padding:5pt 6pt;border-bottom:0.75pt solid #e7ecf1}'
            .'.grid td.n,.grid th.n{text-align:right}';
        $html = '<!DOCTYPE html><html><head><meta charset="utf-8"><style>'.$css.'</style></head><body>'.$inner.'</body></html>';

        $options = new Options();
        $options->set('isRemoteEnabled', true);
        $options->set('chroot', array(Main::lib_path(), Main::app_path()));
        $dompdf = new Dompdf($options);
        $dompdf->loadHtml($html);
        $dompdf->setPaper('letter', 'portrait');
        $dompdf->render();

        return $dompdf->output();
    }
}
