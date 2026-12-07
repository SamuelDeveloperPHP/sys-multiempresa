<?php

namespace App\Services\Frota;

class MovementAddress
{
    public static function rules(string $prefix, bool $required = true): array
    {
        $rules = [$prefix => [$required ? 'required' : 'nullable', 'array:logradouro,numero,complemento,bairro,cidade,uf,cep,latitude,longitude']];
        foreach (['logradouro' => 180, 'numero' => 30, 'cidade' => 100, 'uf' => 2] as $field => $max) {
            $rules["{$prefix}.{$field}"] = [$required ? 'required' : "required_with:{$prefix}", 'string', "max:{$max}"];
        }
        $rules["{$prefix}.uf"][] = 'in:AC,AL,AP,AM,BA,CE,DF,ES,GO,MA,MT,MS,MG,PA,PB,PR,PE,PI,RJ,RN,RS,RO,RR,SC,SP,SE,TO';
        foreach (['complemento' => 180, 'bairro' => 100, 'cep' => 9] as $field => $max) {
            $rules["{$prefix}.{$field}"] = ['nullable', 'string', "max:{$max}"];
        }
        $rules["{$prefix}.latitude"] = ['nullable', 'numeric', 'between:-90,90', "required_with:{$prefix}.longitude"];
        $rules["{$prefix}.longitude"] = ['nullable', 'numeric', 'between:-180,180', "required_with:{$prefix}.latitude"];
        return $rules;
    }

    public static function point(?array $address): ?array
    {
        if (!isset($address['latitude'], $address['longitude']) || !is_numeric($address['latitude']) || !is_numeric($address['longitude'])) return null;
        return [round((float) $address['longitude'], 6), round((float) $address['latitude'], 6)];
    }
}
