<?php

namespace App\Http\Controllers;

use App\Services\PhoneMenu;
use Illuminate\Http\Request;
use Inertia\Inertia;

class PhoneMenuController extends Controller
{
    public function index()
    {
        $this->must('telephony.manage');

        $menu = PhoneMenu::current();

        return Inertia::render('Settings/PhoneMenu', [
            'menu' => $menu,
            'days' => PhoneMenu::DAYS,
            'routes' => PhoneMenu::AFTER_HOURS,
            'sheet' => PhoneMenu::sheet($menu),
        ]);
    }

    public function save(Request $request)
    {
        $this->must('telephony.manage');

        $menu = PhoneMenu::sanitise($request->all());
        PhoneMenu::save($menu);

        return back()->with('success', __('settings.phone_menu_saved'));
    }
}
