/*
 * This file is part of wsc_swplugin_variantenextended.
 *
 * (c) Christian Säum <Christian.Saeum@Web-SEO-Consulting.eu> - Web-SEO-Consulting.eu
 *
 * This source file is subject to the GNU Affero General Public License v3
 * that is bundled with this source code in the file LICENSE.
 */

import SyncService from './sync.service';
import VariantUpdateService from './variant-update.service';
import VariantImageService from './variant-image.service';

const { Application } = Shopware;

// Service names are global: always use the "wsc" prefix, otherwise a core service gets replaced
Application.addServiceProvider('wscVariantPositionSyncService', (container) => {
    const initContainer = Application.getContainer('init');
    return new SyncService(initContainer.httpClient, container.loginService);
});

Application.addServiceProvider('wscVariantUpdateService', (container) => {
    const initContainer = Application.getContainer('init');
    return new VariantUpdateService(initContainer.httpClient, container.loginService);
});

Application.addServiceProvider('wscVariantImageService', (container) => {
    const initContainer = Application.getContainer('init');
    return new VariantImageService(initContainer.httpClient, container.loginService);
});
