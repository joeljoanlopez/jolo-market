<?php

declare(strict_types=1);

namespace App\Suggestions\Domain\Issue;

use App\Suggestions\Domain\ValueObject\SuggestionType;

/**
 * The fields of the repository's issue templates, .github/ISSUE_TEMPLATE/{feature,change,bug}.yml (PD-210),
 * in order and without their markdown blocks. The copy is Spanish because the templates are (PD-88).
 * IssueTemplatesTest fails when this class and the YAML files stop matching.
 */
final class IssueTemplates
{
    private function __construct()
    {
    }

    /**
     * @return list<TemplateField>
     */
    public static function fieldsOf(SuggestionType $type): array
    {
        return match ($type) {
            SuggestionType::Feature => self::feature(),
            SuggestionType::Change => self::change(),
            SuggestionType::Bug => self::bug(),
        };
    }

    /**
     * @return list<TemplateField>
     */
    private static function feature(): array
    {
        return [
            new TemplateField('problem', 'Problema o necesidad', FieldKind::Textarea),
            new TemplateField('proposal', 'Propuesta', FieldKind::Textarea),
            new TemplateField('roles', '¿Quién lo usa?', FieldKind::Dropdown, [
                'Administrador (ADMIN)',
                'Usuario (USER)',
                'Propietario de una lista',
                'Miembro de una lista',
                'Quien despliega o mantiene la instancia',
            ], multiple: true),
            new TemplateField('acceptance', 'Criterios de aceptación', FieldKind::Textarea),
            new TemplateField('out-of-scope', 'Fuera de alcance', FieldKind::Textarea),
            new TemplateField('alternatives', 'Alternativas', FieldKind::Textarea),
            new TemplateField('context', 'Contexto adicional', FieldKind::Textarea),
        ];
    }

    /**
     * @return list<TemplateField>
     */
    private static function change(): array
    {
        return [
            new TemplateField('current', 'Comportamiento actual', FieldKind::Textarea),
            new TemplateField('desired', 'Comportamiento deseado', FieldKind::Textarea),
            new TemplateField('reason', 'Motivo', FieldKind::Textarea),
            new TemplateField('decisions', 'Decisiones afectadas', FieldKind::Input),
            new TemplateField('existing-data', 'Datos existentes y compatibilidad', FieldKind::Textarea),
            new TemplateField('acceptance', 'Criterios de aceptación', FieldKind::Textarea),
            new TemplateField('context', 'Contexto adicional', FieldKind::Textarea),
        ];
    }

    /**
     * @return list<TemplateField>
     */
    private static function bug(): array
    {
        return [
            new TemplateField('actual', 'Qué pasa', FieldKind::Textarea),
            new TemplateField('expected', 'Qué esperabas', FieldKind::Textarea),
            new TemplateField('steps', 'Pasos para reproducirlo', FieldKind::Textarea),
            new TemplateField('area', 'Zona de la aplicación', FieldKind::Dropdown, [
                'Catálogo e importación de precios',
                'Búsqueda y comparación',
                'Listas de la compra',
                'Tickets y gasto',
                'Cuenta, acceso y usuarios',
                'Historial de precios',
                'Apariencia (tema, diseño)',
                'Despliegue, copias de seguridad o entorno de desarrollo',
                'Otra',
            ], fallback: 'Otra'),
            new TemplateField('frequency', '¿Con qué frecuencia pasa?', FieldKind::Dropdown, ['Siempre', 'A veces', 'Solo una vez']),
            new TemplateField('environment', 'Entorno', FieldKind::Dropdown, ['Producción', 'Desarrollo (local)'], fallback: 'Producción'),
            new TemplateField('version', 'Versión', FieldKind::Input),
            new TemplateField('device', 'Dispositivo y navegador', FieldKind::Input),
            new TemplateField('logs', 'Logs', FieldKind::Textarea, render: 'shell'),
            new TemplateField('context', 'Capturas y contexto adicional', FieldKind::Textarea),
        ];
    }
}
