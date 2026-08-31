<?php

namespace NochDigitaler\LohnsteuerRechner\Models;

use Illuminate\Database\Eloquent\Model;

class LohnsteuerParameter extends Model
{
    protected $table = "lohnsteuer_parameter";

    protected $fillable = [
        "gueltig_ab_jahr", "grundfreibetrag", "lohnsteuer_tarif_formel_parameter",
        "kv_beitragssatz_arbeitgeber", "kv_beitragssatz_arbeitnehmer",
        "pv_beitragssatz_arbeitgeber", "pv_beitragssatz_arbeitnehmer", "pv_kinderlos_zuschlag_prozent",
        "rv_beitragssatz_arbeitgeber", "rv_beitragssatz_arbeitnehmer",
        "av_beitragssatz_arbeitgeber", "av_beitragssatz_arbeitnehmer",
        "bbg_kv_pv_monat", "bbg_rv_av_monat",
        "minijob_grenze", "midijob_obergrenze", "midijob_faktor_f", "minijob_pauschalsteuer_satz",
        "soli_freigrenze_monat", "soli_freigrenze_monat_klasse_3", "soli_satz",
        "kirchensteuersatz_acht_prozent", "kirchensteuersatz_neun_prozent",
        "quelle_notiz", "ist_bestaetigt",
    ];

    protected $casts = [
        "grundfreibetrag" => "decimal:2",
        "lohnsteuer_tarif_formel_parameter" => "array",
        "kv_beitragssatz_arbeitgeber" => "decimal:2",
        "kv_beitragssatz_arbeitnehmer" => "decimal:2",
        "pv_beitragssatz_arbeitgeber" => "decimal:2",
        "pv_beitragssatz_arbeitnehmer" => "decimal:2",
        "pv_kinderlos_zuschlag_prozent" => "decimal:2",
        "rv_beitragssatz_arbeitgeber" => "decimal:2",
        "rv_beitragssatz_arbeitnehmer" => "decimal:2",
        "av_beitragssatz_arbeitgeber" => "decimal:2",
        "av_beitragssatz_arbeitnehmer" => "decimal:2",
        "bbg_kv_pv_monat" => "decimal:2",
        "bbg_rv_av_monat" => "decimal:2",
        "minijob_grenze" => "decimal:2",
        "midijob_obergrenze" => "decimal:2",
        "midijob_faktor_f" => "decimal:4",
        "minijob_pauschalsteuer_satz" => "decimal:2",
        "soli_freigrenze_monat" => "decimal:2",
        "soli_freigrenze_monat_klasse_3" => "decimal:2",
        "soli_satz" => "decimal:2",
        "kirchensteuersatz_acht_prozent" => "decimal:2",
        "kirchensteuersatz_neun_prozent" => "decimal:2",
        "ist_bestaetigt" => "boolean",
    ];

    /**
     * 8%-Kirchensteuer gilt in Bayern und Baden-Wuerttemberg, ueberall sonst 9% -
     * strukturelle Tatsache, nicht Teil der jaehrlich schwankenden Beitragssaetze,
     * daher hier als stabile Zuordnung statt als weiteres konfigurierbares Feld.
     */
    public function kirchensteuersatzFuerBundesland(?string $bundesland): float
    {
        $achtProzentBundeslaender = ["BW", "BY"];

        return in_array($bundesland, $achtProzentBundeslaender, true)
            ? (float) $this->kirchensteuersatz_acht_prozent
            : (float) $this->kirchensteuersatz_neun_prozent;
    }

    /**
     * Die monatliche Soli-Freigrenze ist bei Steuerklasse III (Splittingverfahren) doppelt so
     * hoch wie bei den uebrigen Klassen - direkte Folge davon, dass bei Klasse III das
     * Einkommen fuer die Tarifformel halbiert und die Steuer anschliessend verdoppelt wird.
     */
    public function soliFreigrenzeFuerSteuerklasse(int $steuerklasse): float
    {
        return $steuerklasse === 3
            ? (float) ($this->soli_freigrenze_monat_klasse_3 ?? $this->soli_freigrenze_monat * 2)
            : (float) $this->soli_freigrenze_monat;
    }
}
