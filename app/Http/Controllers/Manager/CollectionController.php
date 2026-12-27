<?php

namespace App\Http\Controllers\Manager;

use App\Http\Controllers\BoutikFlowController;
use App\Services\CollectionReportPdf;
use App\Services\CollectionReportXlsx;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Inertia\Response;

class CollectionController extends BoutikFlowController
{
    public function index(Request $request): Response
    {
        return $this->page('manager/Collections', 'collections', props: $this->fullCatalog($request));
    }

    public function pdf(Request $request, CollectionReportPdf $report, CollectionReportXlsx $xlsx): \Symfony\Component\HttpFoundation\Response
    {
        $period = (string) $request->query('period', 'all');
        abort_unless($period === 'all' || preg_match('/^\d{4}(-\d{2})?$/', $period), 422);

        $zone = $request->query('zone') ? (string) $request->query('zone') : null;

        $collector = $request->query('collector') ? (string) $request->query('collector') : null;

        // The browser draws the PDF itself: it only needs the numbers.
        if ($request->query('format') === 'json') {
            return response()->json(['rows' => $report->rows($request->user(), $period, $zone, $collector), 'billed' => $report->billedTotal($request->user(), $period, $zone)]);
        }

        if ($request->query('format') === 'xlsx') {
            return response($xlsx->render($request->user(), $period, $zone, $collector), 200, [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                'Content-Disposition' => 'attachment; filename="collections-'.$period.'.xlsx"',
            ]);
        }

        return response($report->render($request->user(), $period, $zone, $collector), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="collections-'.$period.'.pdf"',
        ]);
    }
}
