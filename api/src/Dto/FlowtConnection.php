<?php

namespace App\Dto;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Delete;
use ApiPlatform\Metadata\Put;
use App\State\FlowtConnectionProcessor;
use Symfony\Component\Validator\Constraints as Assert;

#[ApiResource(operations: [
    new Put(uriTemplate: '/flowt-connection', status: 204, output: false, read: false, processor: FlowtConnectionProcessor::class, description: 'Conecta Flowt con un token personal de lectura.'),
    new Delete(uriTemplate: '/flowt-connection', read: false, processor: FlowtConnectionProcessor::class, description: 'Olvida el token de Flowt.'),
])]
final class FlowtConnection
{
    #[Assert\NotBlank]
    #[Assert\Length(max: 500)]
    #[Assert\Regex('/^[\x21-\x7E]+$/', message: 'El token no puede llevar espacios.')]
    #[ApiProperty(readable: false, identifier: false)]
    public string $token = '';
}
