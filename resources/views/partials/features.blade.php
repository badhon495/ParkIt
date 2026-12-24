{{ implode(', ', array_filter([ucfirst($garage->indoor ?? $garage->parking_type), $garage->camera ? 'CC camera' : null, $garage->guard ? 'guard' : null])) }}
