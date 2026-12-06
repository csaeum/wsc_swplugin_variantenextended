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
