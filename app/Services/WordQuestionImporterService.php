<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Question;
use App\Models\QuestionBank;
use App\Models\QuestionOption;
use App\Models\QuestionVersion;
use App\Models\User;
use App\Support\HtmlSanitizer;
use DOMDocument;
use DOMElement;
use DOMXPath;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use ZipArchive;

class WordQuestionImporterService
{
    public const MAX_FILE_BYTES = 5 * 1024 * 1024; // 5 MB
    public const MAX_XML_BYTES = 10 * 1024 * 1024; // 10 MB uncompressed XML guard
    public const MAX_QUESTIONS_PER_IMPORT = 100;

    private const W_NS = 'http://schemas.openxmlformats.org/wordprocessingml/2006/main';
    private const M_NS = 'http://schemas.openxmlformats.org/officeDocument/2006/math';

    /**
     * Generate a valid Microsoft Word (.docx) template file and return its temporary file path.
     */
    public function generateTemplateDocx(?QuestionBank $questionBank = null): string
    {
        $tempPath = tempnam(sys_get_temp_dir(), 'cbt_word_tpl_');
        if ($tempPath === false) {
            throw new InvalidArgumentException('Gagal menyiapkan file sementara untuk template Word.');
        }

        $docxPath = $tempPath . '.docx';
        @unlink($tempPath);

        $zip = new ZipArchive();
        if ($zip->open($docxPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new InvalidArgumentException('Gagal membuat arsip dokumen Word (.docx).');
        }

        $bankTitle = $questionBank
            ? ($questionBank->name . ' — ' . ($questionBank->subject?->name ?? 'Mata Pelajaran') . ' (' . $questionBank->exam_type_label . ')')
            : 'Semua Mata Pelajaran (ASAS / ASTS)';

        $zip->addFromString('[Content_Types].xml', $this->getContentTypesXml());
        $zip->addFromString('_rels/.rels', $this->getRootRelsXml());
        $zip->addFromString('word/_rels/document.xml.rels', $this->getDocumentRelsXml());
        $zip->addFromString('word/styles.xml', $this->getStylesXml());
        $zip->addFromString('word/document.xml', $this->getTemplateDocumentXml($bankTitle));
        $zip->close();

        return $docxPath;
    }

    /**
     * Parse and import Multiple Choice questions from a .docx file into the given QuestionBank.
     *
     * @return array{imported_count: int, status: string, questions: array<int, Question>}
     */
    public function importIntoBank(
        string $filePath,
        QuestionBank $questionBank,
        User $actor,
        string $initialStatus = 'PUBLISHED'
    ): array {
        $status = in_array($initialStatus, ['PUBLISHED', 'DRAFT'], true) ? $initialStatus : 'PUBLISHED';
        $parsedItems = $this->parseDocx($filePath);

        if (empty($parsedItems)) {
            throw new InvalidArgumentException(
                'Tidak ditemukan soal Pilihan Ganda yang valid di dalam file Word. Pastikan Anda menggunakan Tabel Template atau format bernomor (1., A., B., C., D., Kunci: A).'
            );
        }

        if (count($parsedItems) > self::MAX_QUESTIONS_PER_IMPORT) {
            throw new InvalidArgumentException(
                'Jumlah soal dalam satu file melebihi batas maksimal (' . self::MAX_QUESTIONS_PER_IMPORT . ' soal per unggahan).'
            );
        }

        $createdQuestions = DB::transaction(function () use ($parsedItems, $questionBank, $actor, $status) {
            $created = [];

            foreach ($parsedItems as $item) {
                $question = Question::create([
                    'question_bank_id' => $questionBank->id,
                    'status' => $status,
                    'created_by' => $actor->id,
                ]);

                $version = QuestionVersion::create([
                    'question_id' => $question->id,
                    'version' => 1,
                    'type' => 'multiple_choice',
                    'content' => $item['content'],
                    'created_by' => $actor->id,
                ]);

                $question->update(['current_version_id' => $version->id]);

                foreach ($item['options'] as $idx => $opt) {
                    QuestionOption::create([
                        'question_version_id' => $version->id,
                        'content' => $opt['content'],
                        'is_correct' => $opt['is_correct'],
                        'order' => $idx + 1,
                        'weight' => $opt['is_correct'] ? 100 : 0,
                    ]);
                }

                $created[] = $question;
            }

            return $created;
        });

        AuditLog::record(
            'question.import_word',
            $questionBank,
            null,
            [
                'question_bank_id' => $questionBank->id,
                'imported_count' => count($createdQuestions),
                'initial_status' => $status,
            ],
            'success',
            'Import otomatis ' . count($createdQuestions) . ' soal Pilihan Ganda dari file Word'
        );

        return [
            'imported_count' => count($createdQuestions),
            'status' => $status,
            'questions' => $createdQuestions,
        ];
    }

    /**
     * Parse a .docx file into validated Multiple Choice question payloads.
     *
     * @return array<int, array{content: string, options: array<int, array{content: string, is_correct: bool}>}>
     */
    public function parseDocx(string $filePath): array
    {
        if (! is_file($filePath) || ! is_readable($filePath)) {
            throw new InvalidArgumentException('File Word tidak ditemukan atau tidak dapat dibaca.');
        }

        $size = filesize($filePath);
        if ($size === false || $size <= 0 || $size > self::MAX_FILE_BYTES) {
            throw new InvalidArgumentException('Ukuran file Word tidak valid atau melebihi batas 5 MB.');
        }

        $zip = new ZipArchive();
        if ($zip->open($filePath) !== true) {
            throw new InvalidArgumentException('File bukan dokumen Word (.docx) yang valid.');
        }

        try {
            $stat = $zip->statName('word/document.xml');
            if ($stat === false) {
                throw new InvalidArgumentException('Struktur dokumen Word (.docx) tidak memiliki word/document.xml. Pastikan file disimpan dalam format .docx (bukan .doc lama).');
            }

            if (($stat['size'] ?? 0) > self::MAX_XML_BYTES) {
                throw new InvalidArgumentException('Isi dokumen Word terlalu besar untuk diproses secara aman.');
            }

            $documentXml = $zip->getFromName('word/document.xml');
            $numberingXml = $zip->getFromName('word/numbering.xml') ?: null;
        } finally {
            $zip->close();
        }

        if (! is_string($documentXml) || trim($documentXml) === '') {
            throw new InvalidArgumentException('Dokumen Word kosong.');
        }

        $dom = $this->loadSafeXml($documentXml);
        $xpath = new DOMXPath($dom);
        $xpath->registerNamespace('w', self::W_NS);
        $xpath->registerNamespace('m', self::M_NS);

        $numberingMap = $numberingXml ? $this->parseNumberingDefinitions($numberingXml) : [];

        // 1. Try extracting from structured CBT question tables first
        $tableItems = $this->extractFromTables($xpath);

        // 2. Also extract any standalone numbered paragraph questions outside tables
        $paragraphItems = $this->extractFromParagraphs($xpath, $numberingMap);

        $allRawItems = array_merge($tableItems, $paragraphItems);

        return $this->validateAndNormalizeItems($allRawItems);
    }

    private function loadSafeXml(string $xml): DOMDocument
    {
        if (preg_match('/<!(DOCTYPE|ENTITY)\b/i', $xml)) {
            throw new InvalidArgumentException('Dokumen XML mengandung deklarasi entitas yang tidak diizinkan.');
        }

        $dom = new DOMDocument();
        $loaded = $dom->loadXML($xml, LIBXML_NONET | LIBXML_NOWARNING | LIBXML_NOERROR);
        if (! $loaded) {
            throw new InvalidArgumentException('Gagal membaca isi XML dokumen Word.');
        }

        return $dom;
    }

    /**
     * Map Word automatic list definitions: [numId][ilvl] => numFmt ('decimal', 'upperLetter', 'lowerLetter', etc.)
     */
    private function parseNumberingDefinitions(string $numberingXml): array
    {
        try {
            $dom = $this->loadSafeXml($numberingXml);
        } catch (InvalidArgumentException) {
            return [];
        }

        $xpath = new DOMXPath($dom);
        $xpath->registerNamespace('w', self::W_NS);

        $abstractFormats = [];
        foreach ($xpath->query('//w:abstractNum') as $absNode) {
            if (! $absNode instanceof DOMElement) {
                continue;
            }
            $absId = $absNode->getAttributeNS(self::W_NS, 'abstractNumId') ?: $absNode->getAttribute('w:abstractNumId');
            foreach ($xpath->query('./w:lvl', $absNode) as $lvlNode) {
                if (! $lvlNode instanceof DOMElement) {
                    continue;
                }
                $ilvl = $lvlNode->getAttributeNS(self::W_NS, 'ilvl') ?: $lvlNode->getAttribute('w:ilvl') ?: '0';
                $fmtNode = $xpath->query('./w:numFmt', $lvlNode)->item(0);
                $fmt = $fmtNode instanceof DOMElement
                    ? ($fmtNode->getAttributeNS(self::W_NS, 'val') ?: $fmtNode->getAttribute('w:val'))
                    : 'decimal';
                $abstractFormats[$absId][$ilvl] = $fmt;
            }
        }

        $numMap = [];
        foreach ($xpath->query('//w:num') as $numNode) {
            if (! $numNode instanceof DOMElement) {
                continue;
            }
            $numId = $numNode->getAttributeNS(self::W_NS, 'numId') ?: $numNode->getAttribute('w:numId');
            $absRef = $xpath->query('./w:abstractNumId', $numNode)->item(0);
            if ($absRef instanceof DOMElement) {
                $absId = $absRef->getAttributeNS(self::W_NS, 'val') ?: $absRef->getAttribute('w:val');
                if (isset($abstractFormats[$absId])) {
                    $numMap[$numId] = $abstractFormats[$absId];
                }
            }
        }

        return $numMap;
    }

    /**
     * Extract questions from Word tables matching the template structure:
     * [No | Pertanyaan/Soal | Opsi A | Opsi B | Opsi C | Opsi D | (Opsi E) | Kunci]
     */
    private function extractFromTables(DOMXPath $xpath): array
    {
        $items = [];

        foreach ($xpath->query('//w:body/w:tbl') as $tblNode) {
            $rows = $xpath->query('./w:tr', $tblNode);
            if ($rows->length < 2) {
                continue;
            }

            $columnMap = null;

            foreach ($rows as $rowIndex => $trNode) {
                $cells = [];
                foreach ($xpath->query('./w:tc', $trNode) as $tcNode) {
                    $cells[] = $this->extractCellHtml($xpath, $tcNode);
                }

                if (count($cells) < 5) {
                    continue;
                }

                $plainCells = array_map(fn ($html) => trim(strip_tags($html)), $cells);

                // Detect header row
                if ($columnMap === null) {
                    $detected = $this->detectTableHeaderColumns($plainCells);
                    if ($detected !== null) {
                        $columnMap = $detected;
                        continue;
                    }

                    // Fallback positional layout if row 0 already starts with a number "1"
                    if ($rowIndex === 0 && preg_match('/^\d+[\.\)]?$/', $plainCells[0]) && count($cells) >= 7) {
                        $columnMap = count($cells) >= 8
                            ? ['question' => 1, 'options' => ['A' => 2, 'B' => 3, 'C' => 4, 'D' => 5, 'E' => 6], 'answer' => 7]
                            : ['question' => 1, 'options' => ['A' => 2, 'B' => 3, 'C' => 4, 'D' => 5], 'answer' => 6];
                    } else {
                        continue;
                    }
                }

                $questionHtml = trim($cells[$columnMap['question']] ?? '');
                $questionPlain = trim(strip_tags($questionHtml));

                // Skip empty rows or repeated header rows
                if ($questionPlain === '' || preg_match('/^(pertanyaan|soal|butir soal)$/i', $questionPlain)) {
                    continue;
                }

                $optionsByLetter = [];
                foreach ($columnMap['options'] as $letter => $colIdx) {
                    $optHtml = trim($cells[$colIdx] ?? '');
                    if (trim(strip_tags($optHtml)) !== '') {
                        $optionsByLetter[$letter] = $optHtml;
                    }
                }

                $rawAnswer = strtoupper(trim(strip_tags($cells[$columnMap['answer']] ?? '')));
                $answerLetter = $this->extractAnswerLetter($rawAnswer);

                $items[] = [
                    'source_label' => 'Baris Tabel #' . (count($items) + 1),
                    'content' => $questionHtml,
                    'options_by_letter' => $optionsByLetter,
                    'answer_letter' => $answerLetter,
                ];
            }
        }

        return $items;
    }

    private function detectTableHeaderColumns(array $plainCells): ?array
    {
        $questionCol = null;
        $answerCol = null;
        $optionCols = [];

        foreach ($plainCells as $idx => $label) {
            $norm = strtolower(preg_replace('/\s+/', ' ', trim($label)));

            if ($questionCol === null && preg_match('/(pertanyaan|butir soal|\bsoal\b|question)/i', $norm)) {
                $questionCol = $idx;
                continue;
            }

            if ($answerCol === null && preg_match('/(kunci|jawaban|answer)/i', $norm)) {
                $answerCol = $idx;
                continue;
            }

            if (preg_match('/^(?:opsi|pilihan|option)?\s*([a-e])(?:\s*\(.*\))?$/i', $norm, $m)) {
                $optionCols[strtoupper($m[1])] = $idx;
            }
        }

        if ($questionCol !== null && $answerCol !== null && count($optionCols) >= 2) {
            ksort($optionCols);
            return [
                'question' => $questionCol,
                'options' => $optionCols,
                'answer' => $answerCol,
            ];
        }

        return null;
    }

    /**
     * Extract numbered Multiple Choice questions from top-level paragraphs:
     * 1. Pertanyaan...
     * A. Opsi A
     * B. Opsi B
     * C. Opsi C
     * D. Opsi D
     * E. Opsi E
     * Kunci: B
     */
    private function extractFromParagraphs(DOMXPath $xpath, array $numberingMap): array
    {
        $items = [];
        $current = null;
        $currentOptionLetter = null;
        $listLetterCounters = [];

        $commitCurrent = function () use (&$items, &$current, &$currentOptionLetter) {
            if ($current !== null && trim(strip_tags($current['content'])) !== '') {
                $items[] = $current;
            }
            $current = null;
            $currentOptionLetter = null;
        };

        foreach ($xpath->query('//w:body/w:p') as $pNode) {
            if (! $pNode instanceof DOMElement) {
                continue;
            }

            $html = trim($this->extractParagraphHtml($xpath, $pNode));
            $plain = trim(html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8'));

            if ($plain === '') {
                continue;
            }

            // Skip instructional headings from template
            if ($current === null && preg_match('/^(template input soal|petunjuk pengisian|format penulisan|contoh penulisan)/i', $plain)) {
                continue;
            }

            // Check Word automatic numbering (<w:numPr>) if present
            $listFmt = null;
            $numIdKey = null;
            $numPr = $xpath->query('./w:pPr/w:numPr', $pNode)->item(0);
            if ($numPr instanceof DOMElement) {
                $numIdNode = $xpath->query('./w:numId', $numPr)->item(0);
                $ilvlNode = $xpath->query('./w:ilvl', $numPr)->item(0);
                $numId = $numIdNode instanceof DOMElement ? ($numIdNode->getAttributeNS(self::W_NS, 'val') ?: $numIdNode->getAttribute('w:val')) : null;
                $ilvl = $ilvlNode instanceof DOMElement ? ($ilvlNode->getAttributeNS(self::W_NS, 'val') ?: $ilvlNode->getAttribute('w:val')) : '0';
                if ($numId && isset($numberingMap[$numId][$ilvl])) {
                    $listFmt = $numberingMap[$numId][$ilvl];
                    $numIdKey = $numId . ':' . $ilvl;
                }
            }

            // 1. Answer key line: "Kunci: B" / "Kunci Jawaban: B" / "Jawaban: B" / "Answer: B"
            if (preg_match('/^(?:kunci(?:\s+jawaban)?|jawaban(?:\s+benar)?|answer)\s*[:=]\s*([A-Ea-e])\b/ui', $plain, $ansMatch)) {
                if ($current !== null) {
                    $current['answer_letter'] = strtoupper($ansMatch[1]);
                    $commitCurrent();
                }
                continue;
            }

            // 2. Explicit Question Number line: "1. ...", "1) ...", "Soal 1: ...", "No. 1 ..."
            if (preg_match('/^(?:soal\s+|no\.?\s*)?(\d{1,3})\s*[\.\)\:]\s*(.+)$/isu', $plain)) {
                $commitCurrent();
                $cleanHtml = trim((string) preg_replace('/^(?:<(?:strong|b|em|i|u)>\s*)*(?:soal\s+|no\.?\s*)?\d{1,3}\s*[\.\)\:]\s*(?:<\/(?:strong|b|em|i|u)>\s*)*/isu', '', $html, 1));
                $current = [
                    'source_label' => 'Soal #' . (count($items) + 1),
                    'content' => $cleanHtml !== '' ? $cleanHtml : $html,
                    'options_by_letter' => [],
                    'answer_letter' => null,
                ];
                $listLetterCounters = [];
                continue;
            }

            // 2b. Word Auto-Numbered Question (decimal list at top level)
            if ($listFmt === 'decimal') {
                $commitCurrent();
                $current = [
                    'source_label' => 'Soal #' . (count($items) + 1),
                    'content' => $html,
                    'options_by_letter' => [],
                    'answer_letter' => null,
                ];
                $listLetterCounters = [];
                continue;
            }

            // 3. Explicit Option line: "A. ...", "A) ...", "*B. ..." (asterisk marks correct option!)
            if ($current !== null && preg_match('/^(\*)?\s*([A-Ea-e])\s*[\.\)]\s*(.+)$/isu', $plain, $optMatch)) {
                $isStarred = ($optMatch[1] ?? '') === '*';
                $letter = strtoupper($optMatch[2]);
                $cleanOptHtml = trim((string) preg_replace('/^(?:<(?:strong|b|em|i|u)>\s*)*\*?\s*[A-Ea-e]\s*[\.\)]\s*(?:<\/(?:strong|b|em|i|u)>\s*)*/isu', '', $html, 1));
                $current['options_by_letter'][$letter] = $cleanOptHtml !== '' ? $cleanOptHtml : trim($optMatch[3]);
                if ($isStarred) {
                    $current['answer_letter'] = $letter;
                }
                $currentOptionLetter = $letter;
                continue;
            }

            // 3b. Word Auto-Lettered Option (upperLetter / lowerLetter)
            if ($current !== null && in_array($listFmt, ['upperLetter', 'lowerLetter'], true) && $numIdKey !== null) {
                $idx = $listLetterCounters[$numIdKey] ?? 0;
                $letters = ['A', 'B', 'C', 'D', 'E'];
                if (isset($letters[$idx])) {
                    $letter = $letters[$idx];
                    $listLetterCounters[$numIdKey] = $idx + 1;
                    $isStarred = str_starts_with($plain, '*');
                    $cleanOptHtml = $isStarred ? ltrim($html, "* \t") : $html;
                    $current['options_by_letter'][$letter] = trim($cleanOptHtml);
                    if ($isStarred) {
                        $current['answer_letter'] = $letter;
                    }
                    $currentOptionLetter = $letter;
                    continue;
                }
            }

            // 4. Continuation line for multi-paragraph question stem or option
            if ($current !== null) {
                if ($currentOptionLetter === null) {
                    $current['content'] .= '<br>' . $html;
                } else {
                    $current['options_by_letter'][$currentOptionLetter] .= '<br>' . $html;
                }
            }
        }

        $commitCurrent();

        return $items;
    }

    private function extractCellHtml(DOMXPath $xpath, DOMElement $tcNode): string
    {
        $parts = [];
        foreach ($xpath->query('./w:p', $tcNode) as $pNode) {
            if ($pNode instanceof DOMElement) {
                $line = trim($this->extractParagraphHtml($xpath, $pNode));
                if ($line !== '') {
                    $parts[] = $line;
                }
            }
        }

        return implode('<br>', $parts);
    }

    private function extractParagraphHtml(DOMXPath $xpath, DOMElement $pNode): string
    {
        $buffer = '';

        foreach ($pNode->childNodes as $child) {
            if (! $child instanceof DOMElement) {
                continue;
            }

            $local = $child->localName;

            if ($local === 'r') {
                $buffer .= $this->extractRunHtml($xpath, $child);
            } elseif ($local === 'oMath') {
                $buffer .= $this->extractOMathHtml($xpath, $child, false);
            } elseif ($local === 'oMathPara') {
                foreach ($child->childNodes as $mathChild) {
                    if ($mathChild instanceof DOMElement && $mathChild->localName === 'oMath') {
                        $buffer .= $this->extractOMathHtml($xpath, $mathChild, true);
                    }
                }
            } elseif (in_array($local, ['hyperlink', 'ins', 'smartTag', 'sdt', 'sdtContent'], true)) {
                $buffer .= $this->extractInlineContainerHtml($xpath, $child);
            }
        }

        return $buffer;
    }

    private function extractInlineContainerHtml(DOMXPath $xpath, DOMElement $container): string
    {
        $buffer = '';
        foreach ($container->childNodes as $child) {
            if (! $child instanceof DOMElement) {
                continue;
            }
            $local = $child->localName;
            if ($local === 'r') {
                $buffer .= $this->extractRunHtml($xpath, $child);
            } elseif ($local === 'oMath') {
                $buffer .= $this->extractOMathHtml($xpath, $child, false);
            } elseif ($local === 'oMathPara') {
                foreach ($child->childNodes as $mathChild) {
                    if ($mathChild instanceof DOMElement && $mathChild->localName === 'oMath') {
                        $buffer .= $this->extractOMathHtml($xpath, $mathChild, true);
                    }
                }
            } elseif (in_array($local, ['sdtContent', 'ins', 'hyperlink'], true)) {
                $buffer .= $this->extractInlineContainerHtml($xpath, $child);
            }
        }

        return $buffer;
    }

    private function extractOMathHtml(DOMXPath $xpath, DOMElement $oMathNode, bool $displayMode = false): string
    {
        $latex = trim($this->convertOMathChildrenToLatex($xpath, $oMathNode));
        if ($latex === '') {
            return '';
        }

        $escapedFormula = htmlspecialchars($latex, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $classes = $displayMode ? 'katex-rendered display-mode' : 'katex-rendered';

        return "<span class=\"{$classes}\" data-formula=\"{$escapedFormula}\" contenteditable=\"false\">{$escapedFormula}</span>";
    }

    private function convertOMathChildrenToLatex(DOMXPath $xpath, DOMElement $parent): string
    {
        $out = '';
        foreach ($parent->childNodes as $child) {
            if ($child instanceof DOMElement) {
                $out .= $this->convertOMathNodeToLatex($xpath, $child);
            }
        }

        return $out;
    }

    private function convertOMathNodeToLatex(DOMXPath $xpath, DOMElement $node): string
    {
        $local = $node->localName;

        return match ($local) {
            'oMath', 'e', 'num', 'den', 'sub', 'sup', 'deg', 'lim', 'fName' => $this->convertOMathChildrenToLatex($xpath, $node),

            'r' => $this->convertOMathRunToLatex($xpath, $node),

            't' => $this->mapMathTextToLatex($node->textContent),

            // Fraction: m:f -> \frac{num}{den}
            'f' => $this->convertFractionToLatex($xpath, $node),

            // Radical: m:rad -> \sqrt{e} or \sqrt[deg]{e}
            'rad' => $this->convertRadicalToLatex($xpath, $node),

            // Superscript: m:sSup -> {base}^{sup}
            'sSup' => $this->convertSubSupToLatex($xpath, $node, 'sup'),

            // Subscript: m:sSub -> {base}_{sub}
            'sSub' => $this->convertSubSupToLatex($xpath, $node, 'sub'),

            // Sub-Superscript: m:sSubSup -> {base}_{sub}^{sup}
            'sSubSup' => $this->convertSubSupToLatex($xpath, $node, 'subsup'),

            // Pre-Sub-Superscript: m:sPre -> {}_{sub}^{sup}{base}
            'sPre' => $this->convertPreScriptToLatex($xpath, $node),

            // N-ary operator (integral, sum, product, union, intersection)
            'nary' => $this->convertNaryToLatex($xpath, $node),

            // Delimiters: (), [], {}, ||
            'd' => $this->convertDelimiterToLatex($xpath, $node),

            // Matrix: m:m
            'm' => $this->convertMatrixToLatex($xpath, $node),

            // Function: sin, cos, lim, log, etc.
            'func' => $this->convertFuncToLatex($xpath, $node),

            // Lower / Upper limit: \underset / \overset
            'limLow' => $this->convertLimitToLatex($xpath, $node, true),
            'limUpp' => $this->convertLimitToLatex($xpath, $node, false),

            // Accent (hat, vec, bar, dot)
            'acc' => $this->convertAccentToLatex($xpath, $node),

            // Bar (overline / underline)
            'bar' => $this->convertBarToLatex($xpath, $node),

            // Equation array (aligned equations)
            'eqArr' => $this->convertEqArrToLatex($xpath, $node),

            // Group character (underbrace / overbrace)
            'groupChr' => $this->convertGroupChrToLatex($xpath, $node),

            // Box / BorderBox -> unwrap inner e
            'box', 'borderBox', 'phant' => $this->convertOMathChildrenToLatex($xpath, $node),

            // Ignore property nodes
            'fPr', 'radPr', 'sSupPr', 'sSubPr', 'sSubSupPr', 'sPrePr', 'naryPr', 'dPr', 'mPr', 'funcPr', 'limLowPr', 'limUppPr', 'accPr', 'barPr', 'eqArrPr', 'groupChrPr', 'rPr', 'ctrlPr', 'oMathPr' => '',

            default => $this->convertOMathChildrenToLatex($xpath, $node),
        };
    }

    private function convertOMathRunToLatex(DOMXPath $xpath, DOMElement $rNode): string
    {
        $rawText = '';
        foreach ($rNode->childNodes as $child) {
            if ($child instanceof DOMElement && $child->localName === 't') {
                $rawText .= $child->textContent;
            }
        }

        if ($rawText === '') {
            return '';
        }

        // Check if normal text run (m:rPr/m:nor)
        $norNode = $xpath->query('./m:rPr/m:nor', $rNode)->item(0);
        if ($norNode !== null) {
            $escaped = str_replace(['{', '}', '$', '%', '&', '#'], ['\{', '\}', '\$', '\%', '\&', '\#'], $rawText);
            return '\text{' . $escaped . '}';
        }

        return $this->mapMathTextToLatex($rawText);
    }

    private function mapMathTextToLatex(string $text): string
    {
        $replacements = [
            '×' => '\times ',
            '÷' => '\div ',
            '·' => '\cdot ',
            '±' => '\pm ',
            '∓' => '\mp ',
            '≤' => '\leq ',
            '≥' => '\geq ',
            '≠' => '\neq ',
            '≈' => '\approx ',
            '≡' => '\equiv ',
            '∝' => '\propto ',
            '∞' => '\infty ',
            '°' => '^\circ ',
            '∠' => '\angle ',
            '⊥' => '\perp ',
            '∥' => '\parallel ',
            '△' => '\triangle ',
            '∈' => '\in ',
            '∉' => '\notin ',
            '⊂' => '\subset ',
            '⊆' => '\subseteq ',
            '∪' => '\cup ',
            '∩' => '\cap ',
            '∅' => '\emptyset ',
            '∀' => '\forall ',
            '∃' => '\exists ',
            '⇒' => '\Rightarrow ',
            '⇔' => '\Leftrightarrow ',
            '→' => '\rightarrow ',
            '←' => '\leftarrow ',
            '∑' => '\sum ',
            '∏' => '\prod ',
            '∫' => '\int ',
            '∂' => '\partial ',
            '∇' => '\nabla ',
            '√' => '\sqrt{} ',
            'α' => '\alpha ',
            'β' => '\beta ',
            'γ' => '\gamma ',
            'δ' => '\delta ',
            'ε' => '\varepsilon ',
            'ζ' => '\zeta ',
            'η' => '\eta ',
            'θ' => '\theta ',
            'λ' => '\lambda ',
            'μ' => '\mu ',
            'π' => '\pi ',
            'ρ' => '\rho ',
            'σ' => '\sigma ',
            'τ' => '\tau ',
            'φ' => '\varphi ',
            'ω' => '\omega ',
            'Δ' => '\Delta ',
            'Θ' => '\Theta ',
            'Λ' => '\Lambda ',
            'Σ' => '\Sigma ',
            'Φ' => '\Phi ',
            'Ω' => '\Omega ',
            'ℝ' => '\mathbb{R}',
            'ℤ' => '\mathbb{Z}',
            'ℕ' => '\mathbb{N}',
            'ℚ' => '\mathbb{Q}',
            '−' => '-',
            '–' => '-',
        ];

        return strtr($text, $replacements);
    }

    private function findDirectChild(DOMElement $parent, string $localName): ?DOMElement
    {
        foreach ($parent->childNodes as $child) {
            if ($child instanceof DOMElement && $child->localName === $localName) {
                return $child;
            }
        }
        return null;
    }

    private function getMathAttr(DOMElement $el, string $attr): string
    {
        return $el->getAttributeNS(self::M_NS, $attr)
            ?: $el->getAttribute('m:' . $attr)
            ?: $el->getAttribute($attr);
    }

    private function convertFractionToLatex(DOMXPath $xpath, DOMElement $node): string
    {
        $num = $this->findDirectChild($node, 'num');
        $den = $this->findDirectChild($node, 'den');
        $numLatex = $num ? trim($this->convertOMathChildrenToLatex($xpath, $num)) : '';
        $denLatex = $den ? trim($this->convertOMathChildrenToLatex($xpath, $den)) : '';

        return '\frac{' . $numLatex . '}{' . $denLatex . '}';
    }

    private function convertRadicalToLatex(DOMXPath $xpath, DOMElement $node): string
    {
        $deg = $this->findDirectChild($node, 'deg');
        $e = $this->findDirectChild($node, 'e');
        $degLatex = $deg ? trim($this->convertOMathChildrenToLatex($xpath, $deg)) : '';
        $eLatex = $e ? trim($this->convertOMathChildrenToLatex($xpath, $e)) : '';

        if ($degLatex !== '') {
            return '\sqrt[' . $degLatex . ']{' . $eLatex . '}';
        }

        return '\sqrt{' . $eLatex . '}';
    }

    private function convertSubSupToLatex(DOMXPath $xpath, DOMElement $node, string $mode): string
    {
        $e = $this->findDirectChild($node, 'e');
        $base = $e ? trim($this->convertOMathChildrenToLatex($xpath, $e)) : '';
        $wrappedBase = (mb_strlen($base) > 1 && ! str_starts_with($base, '{')) ? '{' . $base . '}' : $base;

        $sub = $this->findDirectChild($node, 'sub');
        $sup = $this->findDirectChild($node, 'sup');
        $subLatex = $sub ? trim($this->convertOMathChildrenToLatex($xpath, $sub)) : '';
        $supLatex = $sup ? trim($this->convertOMathChildrenToLatex($xpath, $sup)) : '';

        if ($mode === 'sup') {
            return $wrappedBase . '^{' . $supLatex . '}';
        }
        if ($mode === 'sub') {
            return $wrappedBase . '_{' . $subLatex . '}';
        }

        return $wrappedBase . '_{' . $subLatex . '}^{' . $supLatex . '}';
    }

    private function convertPreScriptToLatex(DOMXPath $xpath, DOMElement $node): string
    {
        $e = $this->findDirectChild($node, 'e');
        $sub = $this->findDirectChild($node, 'sub');
        $sup = $this->findDirectChild($node, 'sup');
        $base = $e ? trim($this->convertOMathChildrenToLatex($xpath, $e)) : '';
        $subLatex = $sub ? trim($this->convertOMathChildrenToLatex($xpath, $sub)) : '';
        $supLatex = $sup ? trim($this->convertOMathChildrenToLatex($xpath, $sup)) : '';

        return '{}' . ($subLatex !== '' ? '_{' . $subLatex . '}' : '') . ($supLatex !== '' ? '^{' . $supLatex . '}' : '') . '{' . $base . '}';
    }

    private function convertNaryToLatex(DOMXPath $xpath, DOMElement $node): string
    {
        $chrNode = $xpath->query('./m:naryPr/m:chr', $node)->item(0);
        $chr = $chrNode instanceof DOMElement ? $this->getMathAttr($chrNode, 'val') : '∫';

        $op = match ($chr) {
            '∑' => '\sum',
            '∏' => '\prod',
            '∐' => '\coprod',
            '⋃' => '\bigcup',
            '⋂' => '\bigcap',
            '∬' => '\iint',
            '∭' => '\iiint',
            '∮' => '\oint',
            default => '\int',
        };

        $sub = $this->findDirectChild($node, 'sub');
        $sup = $this->findDirectChild($node, 'sup');
        $e = $this->findDirectChild($node, 'e');

        $subLatex = $sub ? trim($this->convertOMathChildrenToLatex($xpath, $sub)) : '';
        $supLatex = $sup ? trim($this->convertOMathChildrenToLatex($xpath, $sup)) : '';
        $eLatex = $e ? trim($this->convertOMathChildrenToLatex($xpath, $e)) : '';

        $res = $op;
        if ($subLatex !== '') {
            $res .= '_{' . $subLatex . '}';
        }
        if ($supLatex !== '') {
            $res .= '^{' . $supLatex . '}';
        }

        return $res . ' ' . $eLatex;
    }

    private function convertDelimiterToLatex(DOMXPath $xpath, DOMElement $node): string
    {
        $begNode = $xpath->query('./m:dPr/m:begChr', $node)->item(0);
        $endNode = $xpath->query('./m:dPr/m:endChr', $node)->item(0);
        $beg = $begNode instanceof DOMElement ? $this->getMathAttr($begNode, 'val') : '(';
        $end = $endNode instanceof DOMElement ? $this->getMathAttr($endNode, 'val') : ')';

        $mapDelim = fn (string $c) => match ($c) {
            '' => '.',
            '{' => '\{',
            '}' => '\}',
            '⟨' => '\langle',
            '⟩' => '\rangle',
            default => $c,
        };

        $parts = [];
        foreach ($node->childNodes as $child) {
            if ($child instanceof DOMElement && $child->localName === 'e') {
                $parts[] = trim($this->convertOMathChildrenToLatex($xpath, $child));
            }
        }

        return '\left' . $mapDelim($beg) . ' ' . implode(', ', $parts) . ' \right' . $mapDelim($end);
    }

    private function convertMatrixToLatex(DOMXPath $xpath, DOMElement $node): string
    {
        $rows = [];
        foreach ($node->childNodes as $mr) {
            if ($mr instanceof DOMElement && $mr->localName === 'mr') {
                $cols = [];
                foreach ($mr->childNodes as $e) {
                    if ($e instanceof DOMElement && $e->localName === 'e') {
                        $cols[] = trim($this->convertOMathChildrenToLatex($xpath, $e));
                    }
                }
                $rows[] = implode(' & ', $cols);
            }
        }

        return '\begin{matrix} ' . implode(' \\\\ ', $rows) . ' \end{matrix}';
    }

    private function convertFuncToLatex(DOMXPath $xpath, DOMElement $node): string
    {
        $fNameNode = $this->findDirectChild($node, 'fName');
        $eNode = $this->findDirectChild($node, 'e');
        $name = $fNameNode ? trim($this->convertOMathChildrenToLatex($xpath, $fNameNode)) : '';
        $arg = $eNode ? trim($this->convertOMathChildrenToLatex($xpath, $eNode)) : '';

        $knownFuncs = ['sin', 'cos', 'tan', 'csc', 'sec', 'cot', 'arcsin', 'arccos', 'arctan', 'sinh', 'cosh', 'tanh', 'log', 'ln', 'lim', 'max', 'min', 'sup', 'inf', 'det', 'gcd'];
        $cleanName = trim(str_replace(['\text{', '}'], '', $name));

        if (in_array(strtolower($cleanName), $knownFuncs, true)) {
            return '\\' . strtolower($cleanName) . ' ' . $arg;
        }

        return $name . ' ' . $arg;
    }

    private function convertLimitToLatex(DOMXPath $xpath, DOMElement $node, bool $isLower): string
    {
        $e = $this->findDirectChild($node, 'e');
        $lim = $this->findDirectChild($node, 'lim');
        $eLatex = $e ? trim($this->convertOMathChildrenToLatex($xpath, $e)) : '';
        $limLatex = $lim ? trim($this->convertOMathChildrenToLatex($xpath, $lim)) : '';

        if ($isLower && str_contains(strtolower($eLatex), 'lim')) {
            return '\lim_{' . $limLatex . '} ';
        }

        return ($isLower ? '\underset{' : '\overset{') . $limLatex . '}{' . $eLatex . '}';
    }

    private function convertAccentToLatex(DOMXPath $xpath, DOMElement $node): string
    {
        $chrNode = $xpath->query('./m:accPr/m:chr', $node)->item(0);
        $chr = $chrNode instanceof DOMElement ? $this->getMathAttr($chrNode, 'val') : '^';
        $e = $this->findDirectChild($node, 'e');
        $eLatex = $e ? trim($this->convertOMathChildrenToLatex($xpath, $e)) : '';

        $cmd = match ($chr) {
            '→', "\u{20D7}" => '\vec',
            '¯', "\u{0304}" => '\bar',
            '~', "\u{0303}" => '\tilde',
            '˙', "\u{0307}" => '\dot',
            '¨', "\u{0308}" => '\ddot',
            default => '\hat',
        };

        return $cmd . '{' . $eLatex . '}';
    }

    private function convertBarToLatex(DOMXPath $xpath, DOMElement $node): string
    {
        $posNode = $xpath->query('./m:barPr/m:pos', $node)->item(0);
        $pos = $posNode instanceof DOMElement ? $this->getMathAttr($posNode, 'val') : 'top';
        $e = $this->findDirectChild($node, 'e');
        $eLatex = $e ? trim($this->convertOMathChildrenToLatex($xpath, $e)) : '';

        return ($pos === 'bot' ? '\underline{' : '\overline{') . $eLatex . '}';
    }

    private function convertEqArrToLatex(DOMXPath $xpath, DOMElement $node): string
    {
        $rows = [];
        foreach ($node->childNodes as $e) {
            if ($e instanceof DOMElement && $e->localName === 'e') {
                $rows[] = trim($this->convertOMathChildrenToLatex($xpath, $e));
            }
        }

        return '\begin{aligned} ' . implode(' \\\\ ', $rows) . ' \end{aligned}';
    }

    private function convertGroupChrToLatex(DOMXPath $xpath, DOMElement $node): string
    {
        $posNode = $xpath->query('./m:groupChrPr/m:pos', $node)->item(0);
        $pos = $posNode instanceof DOMElement ? $this->getMathAttr($posNode, 'val') : 'bot';
        $e = $this->findDirectChild($node, 'e');
        $eLatex = $e ? trim($this->convertOMathChildrenToLatex($xpath, $e)) : '';

        return ($pos === 'top' ? '\overbrace{' : '\underbrace{') . $eLatex . '}';
    }

    private function extractRunHtml(DOMXPath $xpath, DOMElement $rNode): string
    {
        $text = '';

        foreach ($rNode->childNodes as $node) {
            if (! $node instanceof DOMElement) {
                continue;
            }
            if ($node->localName === 't') {
                $text .= htmlspecialchars($node->textContent, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            } elseif ($node->localName === 'br') {
                $text .= '<br>';
            } elseif ($node->localName === 'tab') {
                $text .= ' ';
            }
        }

        if ($text === '') {
            return '';
        }

        $rPr = $xpath->query('./w:rPr', $rNode)->item(0);
        if ($rPr instanceof DOMElement) {
            $vertAlign = $xpath->query('./w:vertAlign', $rPr)->item(0);
            if ($vertAlign instanceof DOMElement) {
                $alignVal = $vertAlign->getAttributeNS(self::W_NS, 'val') ?: $vertAlign->getAttribute('w:val');
                if ($alignVal === 'superscript') {
                    $text = "<sup>{$text}</sup>";
                } elseif ($alignVal === 'subscript') {
                    $text = "<sub>{$text}</sub>";
                }
            }

            if ($this->hasEnabledRunProp($xpath, $rPr, 'u')) {
                $text = "<u>{$text}</u>";
            }
            if ($this->hasEnabledRunProp($xpath, $rPr, 'i')) {
                $text = "<em>{$text}</em>";
            }
            if ($this->hasEnabledRunProp($xpath, $rPr, 'b')) {
                $text = "<strong>{$text}</strong>";
            }
        }

        return $text;
    }

    private function hasEnabledRunProp(DOMXPath $xpath, DOMElement $rPr, string $tag): bool
    {
        $node = $xpath->query("./w:{$tag}", $rPr)->item(0);
        if (! $node instanceof DOMElement) {
            return false;
        }
        $val = strtolower($node->getAttributeNS(self::W_NS, 'val') ?: $node->getAttribute('w:val') ?: 'true');

        return ! in_array($val, ['0', 'false', 'none'], true);
    }

    private function extractAnswerLetter(string $rawAnswer): ?string
    {
        if ($rawAnswer === '') {
            return null;
        }

        if (preg_match('/^(?:OPSI|PILIHAN|JAWABAN|KUNCI)?\s*[:=]?\s*([A-E])\b/i', $rawAnswer, $m)) {
            return strtoupper($m[1]);
        }

        return null;
    }

    /**
     * Validate each extracted question and sanitize HTML content & options.
     */
    private function validateAndNormalizeItems(array $rawItems): array
    {
        $normalized = [];

        foreach ($rawItems as $idx => $raw) {
            $label = $raw['source_label'] ?? ('Soal #' . ($idx + 1));
            $cleanQuestion = trim(HtmlSanitizer::clean((string) ($raw['content'] ?? '')));

            if (trim(strip_tags($cleanQuestion)) === '') {
                throw new InvalidArgumentException("{$label}: Teks pertanyaan kosong.");
            }

            $optionsByLetter = $raw['options_by_letter'] ?? [];
            $answerLetter = $raw['answer_letter'] ?? null;

            if (count($optionsByLetter) < 2) {
                throw new InvalidArgumentException("{$label}: Soal Pilihan Ganda minimal harus memiliki 2 opsi jawaban (A, B, dst.).");
            }

            if (! $answerLetter) {
                throw new InvalidArgumentException("{$label}: Kunci jawaban belum diisi (gunakan huruf A, B, C, D, atau E).");
            }

            if (! isset($optionsByLetter[$answerLetter])) {
                $available = implode(', ', array_keys($optionsByLetter));
                throw new InvalidArgumentException(
                    "{$label}: Kunci jawaban '{$answerLetter}' tidak sesuai dengan opsi yang terisi ({$available})."
                );
            }

            $optionsList = [];
            foreach (['A', 'B', 'C', 'D', 'E'] as $letter) {
                if (! isset($optionsByLetter[$letter])) {
                    continue;
                }
                $cleanOpt = trim(HtmlSanitizer::clean((string) $optionsByLetter[$letter]));
                if (trim(strip_tags($cleanOpt)) === '') {
                    continue;
                }
                $optionsList[] = [
                    'content' => $cleanOpt,
                    'is_correct' => $letter === $answerLetter,
                ];
            }

            $correctCount = count(array_filter($optionsList, fn ($o) => $o['is_correct']));
            if (count($optionsList) < 2 || $correctCount !== 1) {
                throw new InvalidArgumentException("{$label}: Pastikan opsi jawaban terisi dan memiliki tepat 1 kunci jawaban yang benar.");
            }

            $normalized[] = [
                'content' => $cleanQuestion,
                'options' => $optionsList,
            ];
        }

        return $normalized;
    }

    private function getContentTypesXml(): string
    {
        return <<<'XML'
<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">
    <Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>
    <Default Extension="xml" ContentType="application/xml"/>
    <Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/>
    <Override PartName="/word/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.styles+xml"/>
</Types>
XML;
    }

    private function getRootRelsXml(): string
    {
        return <<<'XML'
<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">
    <Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="word/document.xml"/>
</Relationships>
XML;
    }

    private function getDocumentRelsXml(): string
    {
        return <<<'XML'
<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">
    <Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>
</Relationships>
XML;
    }

    private function getStylesXml(): string
    {
        return <<<'XML'
<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<w:styles xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main">
    <w:docDefaults>
        <w:rPrDefault>
            <w:rPr>
                <w:rFonts w:ascii="Calibri" w:hAnsi="Calibri" w:cs="Calibri"/>
                <w:sz w:val="22"/>
            </w:rPr>
        </w:rPrDefault>
    </w:docDefaults>
</w:styles>
XML;
    }

    private function getTemplateDocumentXml(string $bankTitle): string
    {
        $escapedBankTitle = htmlspecialchars($bankTitle, ENT_XML1 | ENT_QUOTES, 'UTF-8');

        return <<<XML
<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main">
    <w:body>
        <w:p>
            <w:r>
                <w:rPr><w:b/><w:sz w:val="28"/><w:color w:val="1E3A5F"/></w:rPr>
                <w:t>TEMPLATE INPUT SOAL PILIHAN GANDA — CBT SAPMAR</w:t>
            </w:r>
        </w:p>
        <w:p>
            <w:r>
                <w:rPr><w:b/><w:sz w:val="20"/><w:color w:val="3C679A"/></w:rPr>
                <w:t>Target Bank Soal: {$escapedBankTitle}</w:t>
            </w:r>
        </w:p>
        <w:p>
            <w:r>
                <w:rPr><w:sz w:val="20"/><w:color w:val="374151"/></w:rPr>
                <w:t>Petunjuk Pengisian: (1) Khusus soal Pilihan Ganda dengan 1 Kunci Jawaban benar (A/B/C/D/E). (2) Isi atau tambahkan baris pada tabel di bawah ini. Kolom Opsi E bersifat opsional (kosongkan jika hanya 4 pilihan A-D). (3) Hapus atau ganti 2 baris contoh soal sebelum mengunggah file .docx ini ke sistem CBT.</w:t>
            </w:r>
        </w:p>
        <w:tbl>
            <w:tblPr>
                <w:tblW w:w="5000" w:type="pct"/>
                <w:tblBorders>
                    <w:top w:val="single" w:sz="6" w:space="0" w:color="9CA3AF"/>
                    <w:left w:val="single" w:sz="6" w:space="0" w:color="9CA3AF"/>
                    <w:bottom w:val="single" w:sz="6" w:space="0" w:color="9CA3AF"/>
                    <w:right w:val="single" w:sz="6" w:space="0" w:color="9CA3AF"/>
                    <w:insideH w:val="single" w:sz="4" w:space="0" w:color="D1D5DB"/>
                    <w:insideV w:val="single" w:sz="4" w:space="0" w:color="D1D5DB"/>
                </w:tblBorders>
            </w:tblPr>
            <w:tr>
                <w:tc><w:tcPr><w:shd w:val="clear" w:color="auto" w:fill="1E3A5F"/></w:tcPr><w:p><w:r><w:rPr><w:b/><w:color w:val="FFFFFF"/></w:rPr><w:t>No</w:t></w:r></w:p></w:tc>
                <w:tc><w:tcPr><w:shd w:val="clear" w:color="auto" w:fill="1E3A5F"/></w:tcPr><w:p><w:r><w:rPr><w:b/><w:color w:val="FFFFFF"/></w:rPr><w:t>Pertanyaan</w:t></w:r></w:p></w:tc>
                <w:tc><w:tcPr><w:shd w:val="clear" w:color="auto" w:fill="1E3A5F"/></w:tcPr><w:p><w:r><w:rPr><w:b/><w:color w:val="FFFFFF"/></w:rPr><w:t>Opsi A</w:t></w:r></w:p></w:tc>
                <w:tc><w:tcPr><w:shd w:val="clear" w:color="auto" w:fill="1E3A5F"/></w:tcPr><w:p><w:r><w:rPr><w:b/><w:color w:val="FFFFFF"/></w:rPr><w:t>Opsi B</w:t></w:r></w:p></w:tc>
                <w:tc><w:tcPr><w:shd w:val="clear" w:color="auto" w:fill="1E3A5F"/></w:tcPr><w:p><w:r><w:rPr><w:b/><w:color w:val="FFFFFF"/></w:rPr><w:t>Opsi C</w:t></w:r></w:p></w:tc>
                <w:tc><w:tcPr><w:shd w:val="clear" w:color="auto" w:fill="1E3A5F"/></w:tcPr><w:p><w:r><w:rPr><w:b/><w:color w:val="FFFFFF"/></w:rPr><w:t>Opsi D</w:t></w:r></w:p></w:tc>
                <w:tc><w:tcPr><w:shd w:val="clear" w:color="auto" w:fill="1E3A5F"/></w:tcPr><w:p><w:r><w:rPr><w:b/><w:color w:val="FFFFFF"/></w:rPr><w:t>Opsi E</w:t></w:r></w:p></w:tc>
                <w:tc><w:tcPr><w:shd w:val="clear" w:color="auto" w:fill="1E3A5F"/></w:tcPr><w:p><w:r><w:rPr><w:b/><w:color w:val="FFFFFF"/></w:rPr><w:t>Kunci</w:t></w:r></w:p></w:tc>
            </w:tr>
            <w:tr>
                <w:tc><w:p><w:r><w:t>1</w:t></w:r></w:p></w:tc>
                <w:tc><w:p><w:r><w:t>Ibu kota negara Republik Indonesia saat ini adalah...</w:t></w:r></w:p></w:tc>
                <w:tc><w:p><w:r><w:t>Bandung</w:t></w:r></w:p></w:tc>
                <w:tc><w:p><w:r><w:t>Jakarta</w:t></w:r></w:p></w:tc>
                <w:tc><w:p><w:r><w:t>Surabaya</w:t></w:r></w:p></w:tc>
                <w:tc><w:p><w:r><w:t>Medan</w:t></w:r></w:p></w:tc>
                <w:tc><w:p><w:r><w:t>Makassar</w:t></w:r></w:p></w:tc>
                <w:tc><w:p><w:r><w:rPr><w:b/></w:rPr><w:t>B</w:t></w:r></w:p></w:tc>
            </w:tr>
            <w:tr>
                <w:tc><w:p><w:r><w:t>2</w:t></w:r></w:p></w:tc>
                <w:tc><w:p><w:r><w:t>Hasil perhitungan dari 15 x 4 adalah...</w:t></w:r></w:p></w:tc>
                <w:tc><w:p><w:r><w:t>45</w:t></w:r></w:p></w:tc>
                <w:tc><w:p><w:r><w:t>50</w:t></w:r></w:p></w:tc>
                <w:tc><w:p><w:r><w:t>60</w:t></w:r></w:p></w:tc>
                <w:tc><w:p><w:r><w:t>75</w:t></w:r></w:p></w:tc>
                <w:tc><w:p><w:r><w:t>80</w:t></w:r></w:p></w:tc>
                <w:tc><w:p><w:r><w:rPr><w:b/></w:rPr><w:t>C</w:t></w:r></w:p></w:tc>
            </w:tr>
        </w:tbl>
        <w:p>
            <w:r>
                <w:rPr><w:i/><w:sz w:val="18"/><w:color w:val="6B7280"/></w:rPr>
                <w:t>Catatan: Selain menggunakan tabel di atas, sistem juga mendukung format teks bernomor langsung (1. Pertanyaan, lalu baris baru A. ..., B. ..., C. ..., D. ..., E. ..., diakhiri baris Kunci: B).</w:t>
            </w:r>
        </w:p>
        <w:sectPr>
            <w:pgSz w:w="16838" w:h="11906" w:orient="landscape"/>
            <w:pgMar w:top="720" w:right="720" w:bottom="720" w:left="720"/>
        </w:sectPr>
    </w:body>
</w:document>
XML;
    }
}
