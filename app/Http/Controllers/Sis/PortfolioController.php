<?php

namespace App\Http\Controllers\Sis;

use App\Http\Controllers\Controller;
use App\Services\Sis\Portfolio;
use Illuminate\Http\Request;

/** Student portal: a student adds a portfolio item (title and reflection). A teacher approves it later. */
class PortfolioController extends Controller
{
    public function store(Request $request)
    {
        $account = $request->user('student');
        abort_unless($account && $account->enabled && $account->student, 403);
        $data = $request->validate([
            'title' => ['required', 'string', 'max:160'],
            'reflection' => ['nullable', 'string', 'max:2000'],
        ]);
        Portfolio::submit($account->student, $data);

        return redirect('/student')->with('success', __('sis_portal.flash_portfolio_added'));
    }
}
