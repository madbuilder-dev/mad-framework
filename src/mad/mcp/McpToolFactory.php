<?php

namespace Mad\Mcp;

/**
 * McpToolFactory
 *
 * Constroi as instancias de tool a partir do manifest. Um `kind` por classe:
 *   crud -> McpCrudTool | query -> McpQueryTool | custom -> McpCustomTool.
 *
 * Estrutura de dados (forum #561) e so leitura: crud create/update/del dela
 * nao vira tool, mesmo que o manifest a declare.
 */
final class McpToolFactory
{
    /** @return array<int,McpManifestTool> */
    public static function build(McpManifest $manifest): array
    {
        $tools = [];
        foreach ($manifest->tools() as $spec) {
            $kind = (string) ($spec['kind'] ?? 'crud');
            if (! in_array($kind, ['query', 'custom'], true)
                && ! in_array((string) ($spec['verb'] ?? 'list'), ['list', 'read'], true)
                && $manifest->isStructure((string) ($spec['entity'] ?? ''))) {
                continue;
            }
            $tool = match ($kind) {
                'query'  => new McpQueryTool($manifest, $spec),
                'custom' => new McpCustomTool($manifest, $spec),
                default  => new McpCrudTool($manifest, $spec),
            };
            $tools[] = $tool;
        }

        return $tools;
    }
}
