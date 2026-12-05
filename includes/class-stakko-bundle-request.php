<?php
/*
 * includes/class-stakko-bundle-request.php
 * Una richiesta di aggiunta (o aggiornamento) di un bundle nel carrello: dati del form già puliti,
 * gruppi del bundle ed errori raccolti. Viene passata ai filtri stakko_* che i moduli usano per
 * aggiungere le loro regole (modalità di scelta, personalizzazione, unità extra...).
 * Copyright (c) 2025 Gianfranco Greco
 * Licensed under the GNU GPL v2 or later: https://www.gnu.org/licenses/gpl-2.0.html
 */

if (!defined('ABSPATH')) {
    exit;
}

final class Stakko_Bundle_Request
{
    /** @var int ID del prodotto bundle */
    public $product_id;
    /** @var array Gruppi del bundle, come da Stakko_Plugin::get_bundle_groups() */
    public $groups;
    /** @var array Campi previsti del form, con chiavi e valori già puliti (Stakko_Add_To_Cart::read_bundle_form()) */
    public $form_data;
    /** @var string[] Messaggi di errore da mostrare al cliente */
    public $errors = [];

    public function __construct($product_id, array $groups, array $form_data)
    {
        $this->product_id = (int) $product_id;
        $this->groups = $groups;
        $this->form_data = $form_data;
    }

    /** Un campo del form (array per i campi multipli), oppure il valore predefinito. */
    public function posted($key, $default = [])
    {
        return $this->form_data[$key] ?? $default;
    }

    public function add_error($message)
    {
        $this->errors[] = $message;
    }

    public function has_errors()
    {
        return !empty($this->errors);
    }
}
