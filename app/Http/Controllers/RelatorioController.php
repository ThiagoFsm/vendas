<?php

namespace App\Http\Controllers;

use App\Services\RelatorioService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class RelatorioController extends Controller
{
    public function __construct(
        private readonly RelatorioService $relatorioService
    ) {
    }

    public function index(Request $request): View|JsonResponse
    {
        if ($request->ajax() || $request->wantsJson()) {
            return response()->json($this->relatorioService->obterDados());
        }

        return view('relatorios.index');
    }
}
