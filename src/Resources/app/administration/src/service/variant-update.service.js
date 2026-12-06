/*
 * This file is part of wsc_swplugin_variantenextended.
 *
 * (c) Christian Säum <Christian.Saeum@Web-SEO-Consulting.eu> - Web-SEO-Consulting.eu
 *
 * This source file is subject to the GNU Affero General Public License v3
 * that is bundled with this source code in the file LICENSE.
 */

const ApiService = Shopware.Classes.ApiService;

class VariantUpdateService extends ApiService {
    constructor(httpClient, loginService, apiEndpoint = 'wsc-variant-updater') {
        super(httpClient, loginService, apiEndpoint);
    }

    update(payload) {
        const headers = this.getBasicHeaders();

        return this.httpClient
            .post(`_action/${this.getApiBasePath()}/update`, payload, { headers })
            .then((response) => {
                return ApiService.handleResponse(response);
            });
    }

    getConfig() {
        const headers = this.getBasicHeaders();

        return this.httpClient
            .get(`_action/${this.getApiBasePath()}/config`, { headers })
            .then((response) => {
                return ApiService.handleResponse(response);
            });
    }
}

export default VariantUpdateService;
