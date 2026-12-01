<?php

namespace Database\Seeders;

use App\Models\LegalDocument;
use Illuminate\Database\Seeder;

class LegalDocumentDraftSeeder extends Seeder
{
    public function run(): void
    {
        foreach (LegalDocument::TYPES as $type => $title) {
            LegalDocument::firstOrCreate(['scope_key' => 'global', 'type' => $type, 'version' => 1], [
                'title' => $title, 'status' => 'draft', 'effective_at' => now()->startOfDay(),
                'content' => "BORRADOR DE TRABAJO — NO PUBLICAR SIN REVISIÓN LEGAL.\n\n".$title."\n\nCompletar identidad y domicilio del responsable, contacto, alcance real del servicio y canales de atención.\n\nRevisar finalidades, datos tratados, transferencias y proveedores, conservación, derechos y procedimientos que correspondan a este documento.\n\nPara pagos y cancelaciones, verificar periodos contratados, renovaciones y condiciones aplicables. Para cookies, inventariar tecnologías reales antes de definir la política.\n\nEsta plantilla no constituye un aviso ni términos listos para uso público.",
            ]);
        }
    }
}
