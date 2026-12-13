import { inject } from '@angular/core';
import { CanActivateFn, Router } from '@angular/router';
import { AuthService } from './auth.service';

export const connecteGuard: CanActivateFn = () => {
  const auth = inject(AuthService);
  if (auth.connecte()) {
    return true;
  }
  auth.deconnecter(false);
  return inject(Router).createUrlTree(['/connexion']);
};

export const adminGuard: CanActivateFn = () =>
  inject(AuthService).estAdmin() ? true : inject(Router).createUrlTree(['/tableau-de-bord']);
