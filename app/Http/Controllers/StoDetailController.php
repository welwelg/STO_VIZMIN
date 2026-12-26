<?php

namespace App\Http\Controllers;

use App\Actions\Stos\SaveSto;
use App\Http\Requests\ChangeStoDetailRequest;
use App\Models\Sto;
use Illuminate\Http\RedirectResponse;

/**
 * Changes one detail of an STO in place, from its container or the dispatch
 * plan.
 */
class StoDetailController extends Controller
{
    public function __invoke(ChangeStoDetailRequest $request, Sto $sto, SaveSto $saveSto): RedirectResponse
    {
        $saveSto->handle($sto, $request->stoAttributes(), $request->drs(), $request->integer('version'));

        return back();
    }
}
