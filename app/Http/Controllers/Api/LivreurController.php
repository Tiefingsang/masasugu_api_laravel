<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\Order;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

class LivreurController extends Controller
{
    /**
     * Lister les livreurs d'une boutique
     */
    public function index($companyId)
    {
        $user = Auth::user();
        if (!$user) {
            return response()->json(['message' => 'Non authentifié'], 401);
        }

        $company = Company::findOrFail($companyId);

        // Vérifier que l'utilisateur est propriétaire de la boutique
        if ($company->user_id !== $user->id && $user->role !== 'admin') {
            return response()->json(['message' => 'Non autorisé'], 403);
        }

        $livreurs = $company->livreurs()
            ->select('users.id', 'users.name', 'users.email', 'users.phone', 'users.avatar')
            ->get();

        return response()->json(['livreurs' => $livreurs]);
    }

    /**
     * Ajouter un livreur à une boutique (par email)
     */
    public function store(Request $request, $companyId)
    {
        $user = Auth::user();
        if (!$user) {
            return response()->json(['message' => 'Non authentifié'], 401);
        }

        $company = Company::findOrFail($companyId);

        if ($company->user_id !== $user->id && $user->role !== 'admin') {
            return response()->json(['message' => 'Non autorisé'], 403);
        }

        $validated = $request->validate([
            'email' => 'required|email|exists:users,email',
        ]);

        $livreur = User::where('email', $validated['email'])->first();

        if (!$livreur) {
            return response()->json(['message' => 'Utilisateur introuvable'], 404);
        }

        if ($livreur->id === $user->id) {
            return response()->json(['message' => 'Vous ne pouvez pas vous ajouter vous-même'], 400);
        }

        // Vérifier si déjà ajouté
        if ($company->livreurs()->where('users.id', $livreur->id)->exists()) {
            return response()->json(['message' => 'Ce livreur est déjà associé à la boutique'], 400);
        }

        // Ajouter le livreur
        $company->livreurs()->attach($livreur->id);

        // ✅ Mettre à jour le rôle si l'utilisateur est simple client
        if ($livreur->role === 'buyer' || $livreur->role === 'client') {
            $livreur->update(['role' => 'livreur']);
        }

        Log::info('🛵 Livreur ajouté à la boutique', [
            'company_id' => $company->id,
            'livreur_id' => $livreur->id,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Livreur ajouté avec succès',
            'livreur' => $livreur->only(['id', 'name', 'email', 'phone', 'avatar', 'role']),
        ], 201);
    }

    /**
     * Retirer un livreur d'une boutique
     */
    public function destroy($companyId, $livreurId)
    {
        $user = Auth::user();
        if (!$user) {
            return response()->json(['message' => 'Non authentifié'], 401);
        }

        $company = Company::findOrFail($companyId);

        if ($company->user_id !== $user->id && $user->role !== 'admin') {
            return response()->json(['message' => 'Non autorisé'], 403);
        }

        $company->livreurs()->detach($livreurId);

        return response()->json([
            'success' => true,
            'message' => 'Livreur retiré avec succès',
        ]);
    }

    /**
     * Lister les commandes assignées au livreur connecté
     */
    public function myDeliveries(Request $request)
    {
        $user = Auth::user();
        if (!$user) {
            return response()->json(['message' => 'Non authentifié'], 401);
        }

        // ✅ Vérifier que l'utilisateur est bien livreur
        if (!$user->isLivreur() && $user->role !== 'admin') {
            return response()->json(['message' => 'Accès réservé aux livreurs'], 403);
        }

        $status = $request->query('status', 'active');

        $query = Order::with(['items.product', 'user', 'company'])
            ->where('livreur_id', $user->id);

        if ($status === 'active') {
            $query->whereIn('status', ['confirmed', 'shipped']);
        } elseif ($status === 'completed') {
            $query->where('status', 'delivered');
        }

        $orders = $query->orderBy('created_at', 'desc')->get();

        return response()->json(['orders' => $orders]);
    }

    /**
     * Détails d'une commande pour le livreur
     */
    public function showDelivery($id)
    {
        $user = Auth::user();
        if (!$user) {
            return response()->json(['message' => 'Non authentifié'], 401);
        }

        $order = Order::with(['items.product', 'user', 'company', 'livreur'])
            ->where('livreur_id', $user->id)
            ->findOrFail($id);

        return response()->json(['order' => $order]);
    }

    /**
     * Mettre à jour le statut depuis le livreur
     */
    public function updateDeliveryStatus(Request $request, $id)
    {
        $user = Auth::user();
        if (!$user) {
            return response()->json(['message' => 'Non authentifié'], 401);
        }

        $order = Order::with(['user', 'items.product'])
            ->where('livreur_id', $user->id)
            ->findOrFail($id);

        $validated = $request->validate([
            'status' => 'required|in:shipped,delivered',
        ]);

        $newStatus = $validated['status'];

        // ✅ Le livreur ne peut pas confirmer la livraison → seul le client
        if ($newStatus === 'delivered') {
            return response()->json([
                'message' => 'Seul le client peut confirmer la réception. Vous pouvez marquer la commande comme "expédiée".'
            ], 403);
        }

        // ✅ Le livreur peut marquer comme "shipped"
        if ($newStatus === 'shipped' && !in_array($order->status, ['confirmed'])) {
            return response()->json([
                'message' => 'La commande doit être confirmée avant d\'être expédiée.'
            ], 400);
        }

        $order->status = $newStatus;
        $order->save();

        // 🔔 Notifier le client
        try {
            $fcm = new \App\Services\FcmService();
            $client = $order->user;
            if ($client) {
                $fcm->sendToUser(
                    $client,
                    "Votre commande est en route 🚚",
                    "La commande #{$order->id} a été expédiée et sera livrée bientôt.",
                    ['type' => 'order_shipped', 'order_id' => (string) $order->id]
                );
            }
        } catch (\Exception $e) {
            \Log::warning('⚠️ Erreur FCM livreur', ['error' => $e->getMessage()]);
        }

        return response()->json([
            'success' => true,
            'message' => 'Statut mis à jour',
            'order' => $order->fresh(),
        ]);
    }
}
