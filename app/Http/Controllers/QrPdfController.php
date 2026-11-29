<?php

namespace App\Http\Controllers;

use App\Models\DiningTable;
use App\Models\Seat;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use SimpleSoftwareIO\QrCode\Facades\QrCode;

/** Étiquettes QR à imprimer : une par place, 8 par page A4. */
class QrPdfController extends Controller
{
    public function __invoke(Request $request)
    {
        $establishment = $request->user()->establishment;

        $seats = Seat::with('diningTable')
            ->where('active', true)
            ->when($request->integer('table'), fn ($q, $tableId) => $q->where('dining_table_id', $tableId))
            ->get()
            ->sortBy(fn (Seat $s) => sprintf('%05d-%s', (int) $s->diningTable->number, $s->letter))
            ->values();

        $labels = $seats->map(fn (Seat $seat) => [
            'label' => $seat->label(),
            'qr' => 'data:image/svg+xml;base64,'.base64_encode(
                (string) QrCode::format('svg')->size(220)->margin(0)->errorCorrection('M')->generate($seat->url())
            ),
        ]);

        return Pdf::loadView('pdf.qr-labels', ['establishment' => $establishment, 'labels' => $labels])
            ->setPaper('a4')
            ->stream('qr-codes-'.$establishment->slug.'.pdf');
    }
}
