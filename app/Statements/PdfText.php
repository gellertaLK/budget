<?php

namespace App\Statements;

use DOMDocument;
use DOMElement;
use DOMXPath;
use Symfony\Component\Process\Exception\RuntimeException as ProcessException;
use Symfony\Component\Process\Process;

/** Reads the positioned words of a PDF with poppler's pdftotext. */
final class PdfText
{
    public function __construct(private readonly float $timeout = 30.0) {}

    /** @return list<PdfWord> */
    public function words(string $path): array
    {
        $process = new Process(['pdftotext', '-bbox-layout', '--', $path, '-']);
        $process->setTimeout($this->timeout);

        try {
            $process->run();
        } catch (ProcessException $e) {
            throw new StatementException('A fájl nem olvasható PDF.', 0, $e);
        }

        if (! $process->isSuccessful()) {
            throw new StatementException('A fájl nem olvasható PDF.');
        }

        $document = new DOMDocument;
        $previous = libxml_use_internal_errors(true);
        $loaded = $document->loadXML($process->getOutput());
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        if (! $loaded) {
            throw new StatementException('A fájl nem olvasható PDF.');
        }

        $xpath = new DOMXPath($document);
        $words = [];
        $pageNumber = 0;

        foreach ($xpath->query('//*[local-name()="page"]') ?: [] as $page) {
            if (! $page instanceof DOMElement) {
                continue;
            }

            $pageNumber++;

            foreach ($xpath->query('.//*[local-name()="word"]', $page) ?: [] as $word) {
                if (! $word instanceof DOMElement) {
                    continue;
                }

                $words[] = new PdfWord(
                    $pageNumber,
                    (float) $word->getAttribute('xMin'),
                    (float) $word->getAttribute('yMin'),
                    (float) $word->getAttribute('xMax'),
                    $word->textContent,
                );
            }
        }

        return $words;
    }
}
