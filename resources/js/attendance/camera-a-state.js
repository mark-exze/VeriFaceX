export const CameraAState = Object.freeze({
    WAITING: 'waiting',
    VALIDATING_ID: 'validating_id',
    VERIFYING_FACE: 'verifying_face',
    RESULT: 'result',
});

export const canAcceptBarcode = (state, pendingToken) => state === CameraAState.WAITING && !pendingToken;

export const barcodeFormats = ['pdf417', 'qr_code', 'data_matrix', 'aztec', 'code_128', 'code_39', 'code_93', 'codabar', 'ean_13', 'ean_8', 'itf', 'upc_a', 'upc_e'];
