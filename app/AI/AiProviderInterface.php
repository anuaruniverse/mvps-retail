<?php

namespace App\AI;

interface AiProviderInterface
{
    public function prioritize(array $context): string;
}
