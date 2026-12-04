<?php

namespace App\Models;

use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use Illuminate\Support\Str;



// class User extends Authenticatable
// {

class User extends Authenticatable implements MustVerifyEmail
{
    /** @use HasFactory<\Database\Factories\UserFactory> */
    use HasFactory, Notifiable, HasApiTokens;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'username',
        'email',
        'phone',
        'password',
        'slug',
        'role',
        'status',
        'company_id',
        'is_verified',
        'avatar',
        'bio',
        'country',
        'city',
        'address',
        'email_verified_at',
        'last_login_at',
        'last_login_ip',
        'fcm_token',
        'fcm_platform',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
        'fcm_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }
    // Génération automatique du slug à partir du nom
    protected static function boot(){
        parent::boot();

        static::creating(function ($user) {
            if (empty($user->slug)) {
                $user->slug = Str::slug($user->name . '-' . Str::random(6));
            }
        });
    }

    public function company(){
        return $this->hasOne(Company::class);
    }



    /**
     * Détermine si l’utilisateur est administrateur.
     */
    public function isAdmin(): bool
    {
        return $this->role === 'admin';
    }

    /**
     * Détermine si l’utilisateur est vendeur.
     */
    public function isSeller(): bool
    {
        return $this->role === 'seller';
    }

    /**
     * Détermine si l’utilisateur est acheteur.
     */
    public function isBuyer(): bool
    {
        return $this->role === 'buyer';
    }

        /**
     * Relation : wallet du vendeur
     */
    public function wallet()
    {
        return $this->hasOne(SellerWallet::class, 'seller_id');
    }

    /**
     * Relation : transactions du wallet vendeur
     */
    public function walletTransactions()
    {
        return $this->hasMany(WalletTransaction::class, 'seller_id');
    }


    /**
     * Relation : moyens de retrait du vendeur
     */
    public function payoutMethods()
    {
        return $this->hasMany(PayoutMethod::class, 'seller_id');
    }

    /**
     * Relation : demandes de retrait du vendeur
     */
    public function payouts()
    {
        return $this->hasMany(Payout::class, 'seller_id');
    }

    /**
     * Interactions utilisateur (views, likes, achats…)
     */
    public function interactions()
    {
        return $this->hasMany(UserInteraction::class);
    }

    /**
     * Préférences calculées (top catégories, brands…)
     */
    public function preferences()
    {
        return $this->hasOne(UserPreference::class);
    }


    /**
     * Personnaliser l'email de vérification
     */
    public function sendEmailVerificationNotification()
    {
        $this->notify(new \App\Notifications\VerifyEmailNotification());
    }


    /**
     * Boutiques où l'utilisateur est livreur
     */
    public function companiesAsLivreur()
    {
        return $this->belongsToMany(Company::class, 'company_livreur')
            ->withTimestamps();
    }

    /**
     * Commandes assignées à ce livreur
     */
    public function deliveries()
    {
        return $this->hasMany(Order::class, 'livreur_id');
    }

    /**
     * Vérifie si l'utilisateur est livreur
     */
    public function isLivreur(): bool
    {
        return $this->role === 'livreur';
    }



}
