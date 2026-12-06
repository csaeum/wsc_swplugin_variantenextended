const ApiService = Shopware.Classes.ApiService;

class VariantImageService extends ApiService {
    constructor(httpClient, loginService, apiEndpoint = 'wsc-variant-images') {
        super(httpClient, loginService, apiEndpoint);
    }

    assign(payload) {
        const headers = this.getBasicHeaders();

        return this.httpClient
            .post(`_action/${this.getApiBasePath()}/assign`, payload, { headers })
            .then((response) => {
                return ApiService.handleResponse(response);
            });
    }
}

export default VariantImageService;
