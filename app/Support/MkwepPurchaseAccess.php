<?php
namespace App\Support;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class MkwepPurchaseAccess {
 public const PERMISSIONS = ['request'=>'Talep Oluştur','review'=>'Kontrol Et','lab'=>'Laboratuvar Müdürü Onay','gm'=>'Genel Müdür Onay','procurement'=>'Satın Alma / Sipariş','receiving'=>'Mal Kabul'];
 public const ASSIGNMENTS = ['controller'=>'Kontrol Eden','approver'=>'Onaylayan (Laboratuvar Müdürü)','gm_approver'=>'Ek Genel Müdür Onaylayanı','buyer'=>'Satın Alma Yetkilisi','receiver'=>'Mal Kabul Yetkilisi'];
 public static function manager(): bool {return auth()->check() && auth()->user()->hasRole('admin');}
 public static function permissions(User $user): array {return is_array($user->purchase_permissions) ? $user->purchase_permissions : (json_decode((string)$user->getRawOriginal('purchase_permissions'),true) ?: []);}
 public static function can(string $permission, ?User $user=null): bool {
  $user ??= auth()->user(); if (!$user) return false;
  return (self::manager() && (int)$user->id===(int)auth()->id()) || in_array($permission,self::permissions($user),true);
 }
 public static function current(): ?object {return DB::table('mkwep_purchase_settings')->orderByDesc('revision')->first();}
 public static function assigned(object $request,string $role): int {
  $data=is_array($request->assigned_users) ? $request->assigned_users : (json_decode((string)$request->assigned_users,true) ?: []);
  return (int)($data[$role]??0);
 }
 public static function mayAct(object $request,string $role,string $permission): bool {
  return self::assigned($request,$role)>0 && self::assigned($request,$role)===(int)auth()->id() && self::can($permission);
 }
}
