<?php

namespace App\Feeds;

use App\Models\Snapshot;

/** FAA airport status: ground stops, ground delay programs, arrival/departure delays and closures at US airports. */
class FaaStatus extends Fetcher
{
    public function fetch(): int
    {
        $x = $this->xml($this->get()->body());
        $out = [];
        foreach ($x->Delay_type as $t) {
            $type = (string) $t->Name;
            foreach ($t->xpath('.//*[ARPT]') ?: [] as $d) {
                $out[] = ['airport' => (string) $d->ARPT, 'type' => $type, 'reason' => (string) ($d->Reason ?? ''),
                    'avg' => (string) ($d->Avg ?? ''), 'max' => (string) ($d->Max ?? ''), 'end' => (string) ($d->End_Time ?? ''),
                    'detail' => trim((string) ($d->Arrival_Departure->Min ?? '').' '.(string) ($d->Arrival_Departure->Max ?? ''))];
            }
        }
        Snapshot::put($this->key, 'current', ['updated' => (string) $x->Update_Time, 'delays' => $out]);

        return count($out);
    }
}
