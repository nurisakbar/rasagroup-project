<?php

namespace App\Http\Controllers;

use App\Models\Promo;
use App\Support\PromoProducts;

class PromoController extends Controller
{
    public function index()
    {
        $products = PromoProducts::get(withActivePromos: true);

        // Aturan bonus yang sedang berjalan; pembeli yang login hanya melihat yang berlaku untuk tipenya.
        $bonusRules = \App\Models\BonusRule::running()->with(['buyProducts', 'giftProducts'])->orderBy('name')->get();
        $role = auth()->user()?->role;
        if ($role) {
            $bonusRules = $bonusRules->filter(fn ($r) => in_array($role, (array) $r->customer_types, true))->values();
        }

        return view('themes.nest.promo.index', compact('products', 'bonusRules'));
    }

    public function show($slug)
    {
        $promo = Promo::where('slug', $slug)
            ->with(['products' => fn ($q) => $q->where('status', 'active')->with(['category', 'brand', 'warehouseStocks'])])
            ->firstOrFail();

        return view('themes.nest.promo.show', compact('promo'));
    }
}
