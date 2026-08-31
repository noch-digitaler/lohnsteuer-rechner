<?php

namespace NochDigitaler\LohnsteuerRechner;

use NochDigitaler\LohnsteuerRechner\Models\LohnsteuerParameter;

/**
 * Bildet den Kern des amtlichen Lohnsteuer-Programmablaufplans nach: Vorsorgepauschale
 * abziehen, Tarifformel aus §32a EStG auf das Jahreseinkommen anwenden, auf den Monat
 * zurueckrechnen, Solidaritaetszuschlag pruefen.
 *
 * BEWUSSTE VEREINFACHUNGEN:
 * - Die Vorsorgepauschale wird hier direkt aus den tatsaechlichen Arbeitnehmer-SV-Beitraegen
 *   gebildet (RV + KV + PV), nicht ueber die im Original komplexere "Guenstigerpruefung"
 *   mit Mindestvorsorgepauschale.
 * - Steuerklassen II, V und VI werden technisch wie I/IV durch dieselbe Grundtabellen-Formel
 *   gerechnet (V/VI ohne die dort eigentlich fehlenden Frei-/Pauschbetraege, II ohne den
 *   Entlastungsbetrag fuer Alleinerziehende) - der Aufrufer sollte diese Klassen als
 *   pruefpflichtig markieren, diese Klasse tut das nicht selbst.
 * - Solidaritaetszuschlag wird ueber eine monatliche Freigrenze (getrennt nach Steuerklasse III
 *   vs. uebrige Klassen) statt der eigentlichen Lohnsteuer-Jahrestabelle mit Milderungszone
 *   genaehert - die kurze Milderungszone direkt oberhalb der Freigrenze (max. 11,9% des
 *   Differenzbetrags statt voller 5,5%) wird nicht separat abgebildet.
 *
 * WICHTIG: Diese Klasse rechnet nur mit den Werten, die im uebergebenen LohnsteuerParameter
 * stehen - sie enthaelt selbst keine Steuerwerte. Ob die im Parameter hinterlegten Werte fuer
 * das jeweilige Jahr korrekt sind, muss der Aufrufer sicherstellen (siehe README).
 */
class LohnsteuerRechner
{
    /**
     * @return array{lohnsteuer: float, soli: float}
     */
    public function berechneMonatlich(
        float $bruttolohnMonat,
        float $rvArbeitnehmerMonat,
        float $kvArbeitnehmerMonat,
        float $pvArbeitnehmerMonat,
        int $steuerklasse,
        LohnsteuerParameter $parameter
    ): array {
        $jahresbruttolohn = $bruttolohnMonat * 12;
        $vorsorgepauschaleJahr = ($rvArbeitnehmerMonat + $kvArbeitnehmerMonat + $pvArbeitnehmerMonat) * 12;

        $zuVersteuerndesEinkommen = max(0.0, $jahresbruttolohn - $vorsorgepauschaleJahr);

        $jahresLohnsteuer = $steuerklasse === 3
            ? 2 * $this->tarifformel($zuVersteuerndesEinkommen / 2, $parameter)
            : $this->tarifformel($zuVersteuerndesEinkommen, $parameter);

        // Amtliche Rundungsregel: Jahreslohnsteuer wird auf den naechsten vollen Euro abgerundet.
        $jahresLohnsteuer = floor($jahresLohnsteuer);

        $monatlicheLohnsteuer = round($jahresLohnsteuer / 12, 2);

        // Die Freigrenze ist bei Steuerklasse III (Splitting) doppelt so hoch wie bei den
        // uebrigen Klassen - siehe LohnsteuerParameter::soliFreigrenzeFuerSteuerklasse().
        $soliFreigrenze = $parameter->soliFreigrenzeFuerSteuerklasse($steuerklasse);

        $soli = $monatlicheLohnsteuer > $soliFreigrenze
            ? round($monatlicheLohnsteuer * (float) $parameter->soli_satz / 100, 2)
            : 0.0;

        return [
            "lohnsteuer" => $monatlicheLohnsteuer,
            "soli" => $soli,
        ];
    }

    /**
     * Wendet die Tarifzonen aus §32a EStG (in LohnsteuerParameter::lohnsteuer_tarif_formel_parameter
     * hinterlegt) auf ein zu versteuerndes Jahreseinkommen an.
     */
    private function tarifformel(float $zuVersteuerndesEinkommen, LohnsteuerParameter $parameter): float
    {
        $zonen = $parameter->lohnsteuer_tarif_formel_parameter["zonen"] ?? [];

        foreach ($zonen as $zone) {
            if ($zone["bis"] !== null && $zuVersteuerndesEinkommen > (float) $zone["bis"]) {
                continue;
            }

            return match ($zone["formel"]) {
                "null" => 0.0,
                "progressionszone_1" => $this->progressionszone(
                    $zuVersteuerndesEinkommen,
                    (float) $zone["startpunkt"],
                    (float) $zone["y_divisor"],
                    (float) $zone["p1_faktor"],
                    (float) $zone["p1_summand"],
                    0.0
                ),
                "progressionszone_2" => $this->progressionszone(
                    $zuVersteuerndesEinkommen,
                    (float) $zone["startpunkt"],
                    (float) $zone["y_divisor"],
                    (float) $zone["p2_faktor"],
                    (float) $zone["p2_summand"],
                    (float) $zone["sockelbetrag"]
                ),
                "proportionalzone_1", "proportionalzone_2" => ($zuVersteuerndesEinkommen * (float) $zone["satz"]) - (float) $zone["abzug"],
                default => throw new \RuntimeException("Unbekannte Tarifzonen-Formel: {$zone['formel']}"),
            };
        }

        // Letzte Zone hat "bis" => null und wird oben immer getroffen - dieser Punkt ist
        // nur erreichbar, wenn die Konfiguration fehlerhaft/leer ist.
        throw new \RuntimeException("Keine passende Tarifzone fuer zvE {$zuVersteuerndesEinkommen} gefunden - lohnsteuer_tarif_formel_parameter pruefen.");
    }

    private function progressionszone(
        float $zuVersteuerndesEinkommen,
        float $startpunkt,
        float $yDivisor,
        float $faktor,
        float $summand,
        float $sockelbetrag
    ): float {
        $y = ($zuVersteuerndesEinkommen - $startpunkt) / $yDivisor;

        return (($faktor * $y) + $summand) * $y + $sockelbetrag;
    }
}
