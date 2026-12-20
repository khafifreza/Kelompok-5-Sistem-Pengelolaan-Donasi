<?php

namespace App\Http\Controllers;

use App\Models\PaymentMethod;
use App\Models\Program;
use Illuminate\Contracts\View\View;

class ProgramController extends Controller
{
    public function index(): View
    {
        $programs = Program::active()
            ->with('category')
            ->withRaised()
            ->get()
            ->map(fn (Program $program) => $program->toCard())
            ->all();

        return view('program.index', compact('programs'));
    }

    public function show(int $id): View
    {
        $program = Program::active()
            ->with('category')
            ->withRaised()
            ->findOrFail($id)
            ->toDetail();
        $paymentMethods = PaymentMethod::active()
            ->orderBy('type')
            ->orderBy('name')
            ->get();
        $manualTransferConfigured = $paymentMethods->isNotEmpty();

        return view('program.show', compact('program', 'paymentMethods', 'manualTransferConfigured'));
    }
}
