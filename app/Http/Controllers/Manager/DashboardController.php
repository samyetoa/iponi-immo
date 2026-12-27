<?php

namespace App\Http\Controllers\Manager;

use App\Http\Controllers\BoutikFlowController;
use Illuminate\Http\Request;
use Inertia\Response;

class DashboardController extends BoutikFlowController
{
    public function index(Request $request): Response
    {
        return $this->page('manager/Overview', 'overview', props: $this->fullCatalog($request));
    }
}
