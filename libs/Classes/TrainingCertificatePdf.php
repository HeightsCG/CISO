<?php
use Dompdf\Dompdf;
use Dompdf\Options;

/**
 * A learner's training certificate as a one-page landscape PDF in the
 * firm's brand: logo (or name), brand colour, learner, client, program,
 * period, issue date and certificate number.
 */
class TrainingCertificatePdf
{
    /**
     * $certificate: a training_certificates row with first_name, last_name and
     * program_title. $firm: the firm's companies row. $client_name: the
     * learner's organisation (the firm itself for its own team).
     */
    public static function render(array $certificate, array $firm, string $client_name): string
    {
        $brand = ReportRenderer::brand($firm);
        $accent = ReportRenderer::accent($firm);
        $logo = ReportRenderer::logo($firm);
        $fonts = Main::lib_path().'/Fonts';
        $firm_name = self::plain($firm['company_name'] ?? '');
        $learner = trim(self::plain($certificate['first_name'] ?? '').' '.self::plain($certificate['last_name'] ?? ''));
        $title = self::plain($certificate['certificate_title'] ?? '');
        $period = self::plain($certificate['period_label'] ?? '');
        $issued = date('F j, Y', strtotime((string) $certificate['issued_at']));
        $number = self::plain($certificate['certificate_number'] ?? '');

        $e = function ($value) {
            return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
        };

        $html = '<!DOCTYPE html><html><head><meta charset="utf-8"><style>'
            .'@font-face{font-family:"Sans";font-weight:normal;src:url("file://'.$fonts.'/source-sans-3-400-normal.ttf")}'
            .'@font-face{font-family:"Sans";font-weight:bold;src:url("file://'.$fonts.'/source-sans-3-600-normal.ttf")}'
            .'@font-face{font-family:"Serif";font-weight:normal;src:url("file://'.$fonts.'/source-serif-4-400-normal.ttf")}'
            .'@font-face{font-family:"Serif";font-weight:bold;src:url("file://'.$fonts.'/source-serif-4-600-normal.ttf")}'
            .'@page{margin:28pt}'
            .'body{font-family:"Sans";color:#1d2733;margin:0}'
            .'.frame{border:3pt solid '.$brand.';padding:6pt;height:526pt}'
            .'.inner{border:0.75pt solid '.$accent.';height:518pt;text-align:center;padding:0 48pt}'
            .'.head{padding-top:34pt;height:56pt}'
            .'.logo{height:48pt}'
            .'.firm{font-weight:bold;font-size:18pt;color:'.$brand.'}'
            .'.kicker{margin-top:30pt;font-size:13pt;font-weight:bold;letter-spacing:4pt;text-transform:uppercase;color:'.$brand.'}'
                        .'.lead{margin-top:18pt;font-size:11pt;color:#55636f}'
            .'.name{margin:10pt auto 0 auto;font-family:"Serif";font-weight:bold;font-size:30pt;line-height:1.15;color:'.$brand.'}'
            .'.rule{width:300pt;height:1pt;background:'.$accent.';margin:8pt auto 0 auto}'
            .'.org{margin-top:8pt;font-size:12pt;color:#55636f}'
            .'.program{margin-top:6pt;font-family:"Serif";font-size:22pt;font-weight:bold;color:#1d2733}'
            .'.period{margin-top:4pt;font-size:12pt;color:#55636f}'
            .'.facts{width:100%;margin-top:34pt;border-collapse:collapse}'
            .'.facts td{width:50%;text-align:center;vertical-align:top;padding:0 12pt}'
            .'.facts .k{font-size:7.5pt;font-weight:bold;letter-spacing:1.2pt;text-transform:uppercase;color:#7a8794}'
            .'.facts .v{margin-top:3pt;font-size:11pt;font-weight:bold;color:#1d2733}'
            .'</style></head><body>';

        $html .= '<div class="frame"><div class="inner">'
            .'<div class="head">'
            .($logo === null
                ? '<div class="firm">'.$e($firm_name).'</div>'
                : '<img class="logo" src="data:'.$logo['type'].';base64,'.base64_encode($logo['bytes']).'">')
            .'</div>'
            .'<div class="kicker">Certificate of Completion</div>'
            .'<div class="lead">This certifies that</div>'
            .'<div class="name">'.$e($learner).'</div>'
            .'<div class="rule"></div>'
            .($client_name === '' ? '' : '<div class="org">'.$e(self::plain($client_name)).'</div>')
            .'<div class="lead">has completed</div>'
            .'<div class="program">'.$e($title).'</div>'
            .($period === '' ? '' : '<div class="period">'.$e($period).'</div>')
            .'<table class="facts"><tr>'
            .'<td><div class="k">Date Issued</div><div class="v">'.$e($issued).'</div></td>'
            .'<td><div class="k">Certificate Number</div><div class="v">'.$e($number).'</div></td>'
            .'</tr></table>'
            .'</div></div>';

        $html .= '</body></html>';

        $options = new Options();
        $options->setChroot(array(
            $fonts
        ));
        $options->setFontDir(sys_get_temp_dir());
        $options->setFontCache(sys_get_temp_dir());
        $options->setIsRemoteEnabled(false);
        $options->setDefaultFont('Sans');

        $dompdf = new Dompdf($options);
        $dompdf->loadHtml($html);
        $dompdf->setPaper('letter', 'landscape');
        $dompdf->render();
        $footer = $firm_name;

        $dompdf->getCanvas()->page_script(function ($page, $total, $canvas, $metrics) use ($footer) {
            $font = $metrics->getFont('Sans');
            $grey = array(
                0.48,
                0.53,
                0.58
            );
            $width = $canvas->get_width();
            $y = $canvas->get_height() - 18;
            $canvas->text(($width - $metrics->getTextWidth($footer, $font, 7)) / 2, $y, $footer, $font, 7, $grey);
        });

        return $dompdf->output();
    }

    private static function plain($value): string
    {
        return html_entity_decode((string) $value, ENT_QUOTES, 'UTF-8');
    }
}
