/*
 * This file is part of wsc_swplugin_variantenextended.
 *
 * (c) Christian Säum <Christian.Saeum@Web-SEO-Consulting.eu> - Web-SEO-Consulting.eu
 *
 * This source file is subject to the GNU Affero General Public License v3
 * that is bundled with this source code in the file LICENSE.
 */

const ApiService = Shopware.Classes.ApiService;

class SyncService extends ApiService {
    constructor(httpClient, loginService, apiEndpoint = 'wsc-sync-variant-positions') {
        super(httpClient, loginService, apiEndpoint);
    }

    sync(options) {
        const headers = this.getBasicHeaders();

        return this.httpClient
            .post(`_action/${this.getApiBasePath()}/sync`, options, { headers })
            .then((response) => {
                return ApiService.handleResponse(response);
            });
    }

    preview(options) {
        const headers = this.getBasicHeaders();

        return this.httpClient
            .post(`_action/${this.getApiBasePath()}/preview`, options, { headers })
            .then((response) => {
                return ApiService.handleResponse(response);
            });
    }
}

export default SyncService;
