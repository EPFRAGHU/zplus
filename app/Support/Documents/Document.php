<?php

namespace App\Support\Documents;

use Barryvdh\DomPDF\Facade\Pdf;
use Symfony\Component\HttpFoundation\Response;

/**
 * One document, two formats (owner, 1 Dec 2026): the PDF as before, or with ?format=word the same page as a Word
 * file for editing. The Word file is built from the same Blade view, so both always carry the same figures.
 * Word is for the agency's own staff only (gate `billing` or `manage-masters`); the PI portal keeps PDF only.
 */
class Document
{
    /** @param  string  $fileName  the PDF file name; the Word file gets the same name ending in .doc */
    public static function respond(string $view, array $data, string $fileName, string $orientation = 'portrait'): Response
    {
        if (self::wantsWord()) {
            $html = view($view, $data)->render();

            return response(WordFile::fromHtml($html, $orientation), 200, [
                'Content-Type' => 'application/msword',
                'Content-Disposition' => 'attachment; filename="'.preg_replace('/\.pdf$/i', '', $fileName).'.doc"',
            ]);
        }

        return Pdf::loadView($view, $data)->setPaper('a4', $orientation)->stream($fileName);
    }

    public static function wantsWord(): bool
    {
        if (request()->query('format') !== 'word') {
            return false;
        }
        $user = request()->user();
        abort_unless($user && ($user->can('billing') || $user->can('manage-masters')), 403, 'Word files are for the agency\'s staff only.');

        return true;
    }
}
