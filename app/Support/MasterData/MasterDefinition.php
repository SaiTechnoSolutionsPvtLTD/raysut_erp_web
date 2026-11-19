<?php

namespace App\Support\MasterData;

use InvalidArgumentException;

class MasterDefinition
{
    protected array $config;

    public function __construct(array $config)
    {
        $this->config = $config;
    }

    public static function get(string $key): self
    {
        $all = config('master_data.masters', []);
        if (!isset($all[$key])) {
            throw new InvalidArgumentException("Unknown master data definition: {$key}");
        }

        return new self($all[$key]);
    }

    public static function all(): array
    {
        $masters = [];
        foreach (config('master_data.masters', []) as $key => $conf) {
            $masters[$key] = new self($conf);
        }

        return $masters;
    }

    public function getKey(): string
    {
        return $this->config['key'];
    }

    public function getLabel(): string
    {
        return $this->config['label'];
    }

    public function getModelClass(): string
    {
        return $this->config['model'];
    }

    public function getTable(): string
    {
        return $this->config['table'];
    }

    public function getPrimaryKey(): string
    {
        return $this->config['primary_key'];
    }

    public function getNaturalKey(): string
    {
        return $this->config['natural_key'];
    }

    public function getCodeWidth(): int
    {
        return (int) ($this->config['code_width'] ?? 0);
    }

    public function getPermissionModule(): string
    {
        return $this->config['permission_module'] ?? 'Master Data';
    }

    public function getColumns(): array
    {
        return $this->config['columns'] ?? [];
    }

    public function getCleanRules(): array
    {
        return $this->config['cleaning_rules'] ?? [];
    }

    public function getHeaderMap(): array
    {
        $map = [];
        foreach ($this->getColumns() as $field => $col) {
            $header = trim($col['header'] ?? $field);
            $map[strtolower($header)] = $field;

            foreach ($col['aliases'] ?? [] as $alias) {
                $map[strtolower(trim($alias))] = $field;
            }
        }

        return $map;
    }

    public function getTemplateHeadings(): array
    {
        $headings = [];
        foreach ($this->getColumns() as $field => $col) {
            $headings[] = $col['header'] ?? ucfirst(str_replace('_', ' ', $field));
        }

        return $headings;
    }

    public function getExampleRow(): array
    {
        $example = [];
        foreach ($this->getColumns() as $field => $col) {
            $example[] = $col['example'] ?? '';
        }

        return $example;
    }

    public function formatCode(?string $value): string
    {
        $val = trim((string)$value);
        $val = preg_replace('/\s+/', ' ', $val);

        $width = $this->getCodeWidth();
        if ($width > 0 && is_numeric($val)) {
            return str_pad($val, $width, '0', STR_PAD_LEFT);
        }

        return $val;
    }
}
