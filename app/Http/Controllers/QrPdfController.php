<?php

namespace App\Http\Controllers;

use App\Enums\PaymentType;
use App\Models\PaymentMethod;
use App\Models\Seat;
use App\Support\Branding;
use App\Support\QrImage;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;

/**
 * Supports QR à imprimer, aux couleurs de l'établissement. Une place = un QR.
 *  - autocollant : carré 9 × 9 cm à coller sur la table, 6 par page A4 ;
 *  - chevalet    : A4 plié en deux, lisible des deux côtés, 1 place par page ;
 *  - carte       : carte A6 avec photo, 4 par page A4, pour présentoir.
 */
class QrPdfController extends Controller
{
    public const MODELS = [
        'autocollant' => ['Autocollant de table', 'Carré 9 × 9 cm à coller sur la table. 6 par page A4.'],
        'chevalet' => ['Chevalet', 'A4 plié en deux, posé debout, lisible des deux côtés. 1 place par page.'],
        'carte' => ['Carte photo', 'Carte A6 avec votre photo, pour un présentoir. 4 par page A4.'],
    ];

    public function __invoke(Request $request)
    {
        $model = array_key_exists($request->query('modele'), self::MODELS) ? $request->query('modele') : 'autocollant';
        $establishment = $request->user()->establishment;
        $shades = Branding::shades($establishment->brand_color);

        $seats = Seat::with('diningTable')
            ->where('active', true)
            ->when($request->integer('table'), fn ($q, $tableId) => $q->where('dining_table_id', $tableId))
            ->get()
            ->sortBy(fn (Seat $s) => sprintf('%05d-%s', (int) $s->diningTable->number, $s->letter))
            ->values();

        $labels = $seats->map(fn (Seat $seat) => [
            'label' => $seat->label(),
            'table' => $seat->diningTable->number,
            'letter' => $seat->letter,
            'qr' => QrImage::dataUri($seat->url(), $shades[700]),
        ]);

        // Logos des moyens de paiement acceptés, intégrés en base64
        $payments = PaymentMethod::where('active', true)->get()->sortBy(fn ($m) => array_search($m->type, PaymentType::cases(), true))
            ->map(function ($m) {
                $file = public_path($m->type->logoPath());
                $mime = str_ends_with($file, '.svg') ? 'image/svg+xml' : 'image/png';

                return ['label' => $m->type->shortLabel(), 'logo' => is_file($file) ? "data:$mime;base64,".base64_encode(file_get_contents($file)) : null];
            })->values();

        return Pdf::loadView('pdf.qr.'.$model, [
            'establishment' => $establishment,
            'labels' => $labels,
            'c' => $shades,
            'logo' => QrImage::fromStorage($establishment->logo_path, 320, true),
            'cover' => $model === 'carte' ? QrImage::fromStorage($establishment->cover_path, 900, false, 105 / 46) : null,
            'payments' => $payments,
        ])
            ->setPaper('a4')
            ->setOption('isFontSubsettingEnabled', true) // n'embarque que les caractères utilisés : PDF bien plus léger
            ->stream('qr-'.$model.'-'.$establishment->slug.'.pdf');
    }
}
