<?php

namespace App\Services\Assistant;

use App\Models\AiSetting;

class AiConfigResolver
{
    /** La configuración guardada en pantalla tiene prioridad sobre el .env. */
    public function current(): ?AiConfig
    {
        $row = AiSetting::query()->first();

        if ($row) {
            $config = AiConfig::fromSetting($row);

            return $config->isUsable() ? $config : null;
        }

        return AiConfig::fromEnv();
    }
}
