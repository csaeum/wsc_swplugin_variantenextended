import SyncService from './sync.service';
import VariantUpdateService from './variant-update.service';
import VariantImageService from './variant-image.service';

const { Application } = Shopware;

Application.addServiceProvider('syncService', (container) => {
    const initContainer = Application.getContainer('init');
    return new SyncService(initContainer.httpClient, container.loginService);
});

Application.addServiceProvider('variantUpdateService', (container) => {
    const initContainer = Application.getContainer('init');
    return new VariantUpdateService(initContainer.httpClient, container.loginService);
});

Application.addServiceProvider('variantImageService', (container) => {
    const initContainer = Application.getContainer('init');
    return new VariantImageService(initContainer.httpClient, container.loginService);
});
