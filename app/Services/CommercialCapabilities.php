<?php

namespace App\Services;

class CommercialCapabilities
{
    // Internal references only: these do not create standalone purchasable offers.
    public const REFERENCE_PRICES_MXN = ['smart-links' => 79, 'reviews' => 79];
    public const CATALOG = [
        'product-sheets' => ['name' => 'Fichas de producto', 'commercial_layer' => 'adquisicion', 'description' => 'Publica productos y obras mediante fichas digitales con fotografía, descripción, enlace individual, código QR y recepción de solicitudes de clientes interesados'],
        'loyalty' => ['name' => 'Fidelización', 'commercial_layer' => 'retencion', 'description' => 'Tarjetas de visitas y recompensas para clientes de tu negocio.'],
        'reviews' => ['name' => 'Reseñas NFC', 'commercial_layer' => 'adquisicion', 'description' => 'Funcionalidad digital para llegar a tu página de reseñas mediante NFC y QR. No incluye dispositivos físicos.'],
        'smart-links' => ['name' => 'Smart Links', 'commercial_layer' => 'adquisicion', 'description' => 'Comparte enlaces con un destino administrable desde ACERCA.'],
        'microsite' => ['name' => 'Micrositio', 'commercial_layer' => 'adquisicion', 'description' => 'Presenta tu negocio y sus enlaces en una página sencilla.'],
        'menu' => ['name' => 'Menú digital', 'commercial_layer' => 'conversion', 'description' => 'Publica tus categorías y productos en un menú digital.'],
        'appointments' => ['name' => 'Agenda', 'commercial_layer' => 'conversion', 'description' => 'Recibe citas y organiza servicios, profesionales y horarios.'],
        'leads' => ['name' => 'Leads', 'commercial_layer' => 'conversion', 'description' => 'Organiza prospectos y da seguimiento a su estado comercial.'],
    ];

    public const ROUTES = ['reviews' => 'smart-links', 'smart-links' => 'smart-links', 'microsite' => 'microsites', 'product-sheets' => 'microsites', 'menu' => 'menus', 'appointments' => 'services', 'leads' => 'leads', 'loyalty' => 'loyalty'];
}
