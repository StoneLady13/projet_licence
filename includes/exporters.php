<?php
/**
 * Exporters — export CSV (Excel-compatible) et HTML imprimable (PDF via window.print).
 * Pas de dépendance externe (TCPDF/PhpSpreadsheet) pour rester WAMP-friendly.
 */

if (!class_exists('Exporter')) {

class Exporter {
    /**
     * Stream un CSV (UTF-8 + BOM pour Excel).
     * $columns: ['header' => 'sql_or_array_key', ...]
     * $rows: array d'arrays associatifs
     */
    public static function csv($filename, $columns, $rows) {
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $filename . '.csv"');
        header('Cache-Control: max-age=0');

        $out = fopen('php://output', 'w');
        fwrite($out, "\xEF\xBB\xBF"); // BOM UTF-8 pour Excel

        // En-têtes
        fputcsv($out, array_keys($columns), ';');
        // Lignes
        foreach ($rows as $r) {
            $line = [];
            foreach ($columns as $key) {
                $v = $r[$key] ?? '';
                if (is_numeric($v)) {
                    $line[] = str_replace('.', ',', (string)$v); // virgule décimale pour Excel FR
                } else {
                    $line[] = $v;
                }
            }
            fputcsv($out, $line, ';');
        }
        fclose($out);
        exit;
    }

    /**
     * Renvoie une page HTML imprimable (déclenche window.print()).
     * À utiliser pour PDF (l'utilisateur fait "Enregistrer en PDF").
     */
    public static function htmlPrint($title, $headerHTML, $bodyHTML, $autoprint = true) {
        $css = <<<CSS
        * { box-sizing: border-box; font-family: 'Inter', 'Segoe UI', sans-serif; }
        body { margin: 30px; color: #18181b; }
        h1 { font-size: 22px; margin: 0 0 4px; color: #b91c1c; }
        h2 { font-size: 14px; margin: 24px 0 8px; color: #18181b; border-bottom: 2px solid #e02424; padding-bottom: 4px; }
        .meta { color: #71717a; font-size: 12px; margin-bottom: 24px; }
        table { width: 100%; border-collapse: collapse; font-size: 12px; margin: 8px 0 16px; }
        th { background: #f4f4f5; text-align: left; padding: 8px 10px; font-weight: 600; border-bottom: 2px solid #e4e4e7; }
        td { padding: 6px 10px; border-bottom: 1px solid #e4e4e7; }
        tfoot td { font-weight: 700; border-top: 2px solid #e4e4e7; }
        .right { text-align: right; }
        .center { text-align: center; }
        .total { font-size: 14px; font-weight: 700; color: #b91c1c; }
        @media print {
            body { margin: 15mm; }
            .no-print { display: none !important; }
        }
        .toolbar { position: fixed; top: 12px; right: 12px; display: flex; gap: 8px; }
        .toolbar button { background: #e02424; color: #fff; border: none; padding: 8px 14px; border-radius: 8px; cursor: pointer; font-weight: 600; }
        .toolbar button.gray { background: #71717a; }
CSS;
        $auto = $autoprint ? '<script>window.addEventListener("load",()=>setTimeout(()=>window.print(),300));</script>' : '';
        echo "<!DOCTYPE html><html lang=\"fr\"><head><meta charset=\"UTF-8\"><title>" . htmlspecialchars($title) . "</title><style>$css</style></head><body>";
        echo '<div class="toolbar no-print">';
        echo '<button onclick="window.print()">🖨️ Imprimer / Enregistrer en PDF</button>';
        echo '<button class="gray" onclick="window.close()">Fermer</button>';
        echo '</div>';
        echo $headerHTML;
        echo $bodyHTML;
        echo $auto;
        echo "</body></html>";
        exit;
    }

    /**
     * Construit un bloc <table> formaté pour htmlPrint().
     */
    public static function htmlTable($columns, $rows, $totals = []) {
        $h = '<table><thead><tr>';
        foreach ($columns as $label => $key) {
            $h .= '<th>' . htmlspecialchars($label) . '</th>';
        }
        $h .= '</tr></thead><tbody>';
        foreach ($rows as $r) {
            $h .= '<tr>';
            foreach ($columns as $key) {
                $v = $r[$key] ?? '';
                $h .= '<td>' . htmlspecialchars((string)$v) . '</td>';
            }
            $h .= '</tr>';
        }
        $h .= '</tbody>';
        if (!empty($totals)) {
            $h .= '<tfoot><tr>';
            foreach ($columns as $key) {
                $v = $totals[$key] ?? '';
                $h .= '<td class="right">' . htmlspecialchars((string)$v) . '</td>';
            }
            $h .= '</tr></tfoot>';
        }
        $h .= '</table>';
        return $h;
    }
}

} // end class_exists guard
