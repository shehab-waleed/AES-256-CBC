const form = document.getElementById('file-operation-form');
const fileInput = document.getElementById('file');
const fileError = document.getElementById('file-error');
const fileName = document.getElementById('file-name');
const fileSize = document.getElementById('file-size');
const fileExtension = document.getElementById('file-extension');
const fileDetails = document.getElementById('file-details');
const outputNameInput = document.getElementById('output-name');
const outputNameError = document.getElementById('output-name-error');
const submitButton = document.getElementById('submit-button');
const operationInputs = Array.from(document.querySelectorAll('input[name="operation"]'));
const statusDialog = document.getElementById('operation-status');
const statusDialogCloseButton = document.getElementById('operation-status-close');
const statusLabel = document.getElementById('operation-status-label');
const statusMessage = document.getElementById('operation-status-message');
const uploadProgressBar = document.getElementById('upload-progress-bar');
const operationError = document.getElementById('operation-error');
const downloadLink = document.getElementById('download-link');

function selectedOperation() {
    const checkedInput = operationInputs.find((input) => input.checked);

    return checkedInput?.value ?? 'encrypt';
}

function formatBytes(bytes) {
    if (bytes === 0) {
        return '0 B';
    }

    const units = ['B', 'KB', 'MB', 'GB', 'TB'];
    const exponent = Math.min(Math.floor(Math.log(bytes) / Math.log(1024)), units.length - 1);
    const size = bytes / 1024 ** exponent;

    return `${size.toFixed(exponent === 0 ? 0 : 1)} ${units[exponent]}`;
}

function setProgress(percent) {
    const width = Math.min(Math.max(percent, 0), 100);
    uploadProgressBar.style.width = `${width}%`;
    uploadProgressBar.setAttribute('aria-valuenow', String(width));
}

function setProgressLoading(isLoading) {
    uploadProgressBar.classList.toggle('loading', isLoading);
}

function progressForStatus(status) {
    switch (status) {
        case 'processing':
            return 75;
        case 'completed':
        case 'failed':
            return 100;
        case 'queued':
        default:
            return 50;
    }
}

function defaultOutputName() {
    const selectedFile = fileInput.files?.[0];
    const operation = selectedOperation();

    if (!selectedFile) {
        return '';
    }

    if (operation === 'decrypt') {
        return selectedFile.name.endsWith('.enc')
            ? selectedFile.name.slice(0, -4)
            : `${selectedFile.name}.dec`;
    }

    return selectedFile.name.endsWith('.enc')
        ? selectedFile.name
        : `${selectedFile.name}.enc`;
}

function clearOutputNameError() {
    outputNameError.textContent = '';
    outputNameError.classList.add('hidden');
}

function showOutputNameError(message) {
    outputNameError.textContent = message;
    outputNameError.classList.remove('hidden');
}

function getOutputNameError(outputName) {
    const trimmedOutputName = outputName.trim();

    if (trimmedOutputName === '') {
        return 'The output file name is required.';
    }

    const maxLength = Number(outputNameInput.dataset.maxLength) || 255;

    if (trimmedOutputName.length > maxLength) {
        return `The output file name may not be longer than ${maxLength} characters.`;
    }

    if (trimmedOutputName === '.' || trimmedOutputName === '..') {
        return 'The output file name is invalid.';
    }

    if (trimmedOutputName.includes('/') || trimmedOutputName.includes('\\')) {
        return 'The output file name may not contain path separators.';
    }

    if (/[\u0000-\u001F]/.test(trimmedOutputName)) {
        return 'The output file name contains invalid characters.';
    }

    return null;
}

function validateOutputName() {
    const error = getOutputNameError(outputNameInput.value);

    if (error === null) {
        clearOutputNameError();

        return true;
    }

    showOutputNameError(error);

    return false;
}

function isSelectedFileTooLarge() {
    const selectedFile = fileInput.files?.[0];
    const maxUploadBytes = Number(fileInput.dataset.maxUploadBytes);

    return selectedFile !== undefined && maxUploadBytes > 0 && selectedFile.size > maxUploadBytes;
}

function validateSelectedFile() {
    if (!isSelectedFileTooLarge()) {
        fileError.textContent = '';
        fileError.classList.add('hidden');

        return true;
    }

    fileError.textContent = `The file may not be larger than ${formatBytes(Number(fileInput.dataset.maxUploadBytes))}.`;
    fileError.classList.remove('hidden');

    return false;
}

function updateFileDetails() {
    const selectedFile = fileInput.files?.[0];

    if (!selectedFile) {
        fileDetails.classList.add('hidden');
        fileName.textContent = '';
        fileSize.textContent = '';
        fileExtension.textContent = '';

        return;
    }

    const extension = selectedFile.name.includes('.')
        ? selectedFile.name.split('.').pop() ?? ''
        : '';

    fileName.textContent = selectedFile.name;
    fileSize.textContent = formatBytes(selectedFile.size);
    fileExtension.textContent = extension === '' ? 'None' : `.${extension.toLowerCase()}`;
    fileDetails.classList.remove('hidden');
}

function updateOutputName() {
    outputNameInput.value = defaultOutputName();
    updateSubmitState();
}

function updateSubmitState() {
    submitButton.disabled = fileInput.files?.[0] === undefined
        || isSelectedFileTooLarge()
        || outputNameInput.value.trim() === '';
}

function showOperationError(message) {
    operationError.textContent = message;
    operationError.classList.remove('hidden');
}

function clearOperationError() {
    operationError.textContent = '';
    operationError.classList.add('hidden');
}

function setOperationStatus(label, message) {
    statusLabel.textContent = label;
    statusMessage.textContent = message;
}

function closeOperationStatus() {
    statusDialog.close();
}

function setDownloadAvailability(isAvailable) {
    if (isAvailable) {
        downloadLink.classList.remove('cursor-not-allowed', 'opacity-50');
        downloadLink.classList.add('cursor-pointer');
        downloadLink.setAttribute('aria-disabled', 'false');

        return;
    }

    downloadLink.classList.remove('cursor-pointer');
    downloadLink.classList.add('cursor-not-allowed', 'opacity-50');
    downloadLink.setAttribute('aria-disabled', 'true');
    downloadLink.removeAttribute('href');
}

function showCompletedOperation(operation) {
    const outputName = operation.output_name ?? outputNameInput.value.trim();

    setDownloadAvailability(true);
    downloadLink.href = operation.download_url;
    downloadLink.dataset.outputName = outputName;
    downloadLink.textContent = `Download ${outputName}`;
    setProgress(100);
    setProgressLoading(false);
    setOperationStatus('Completed', 'The file is ready to download.');
    submitButton.disabled = false;
}

function showFailedOperation(operation) {
    setDownloadAvailability(false);
    downloadLink.textContent = 'Download unavailable';
    setProgress(100);
    setProgressLoading(false);
    setOperationStatus('Failed', 'The file operation failed.');
    showOperationError(operation.message ?? 'The file operation could not be completed.');
    submitButton.disabled = false;
}

function subscribeToOperation(operationId) {
    const eventSource = new EventSource(`/api/v1/file-operations/${operationId}/events`);

    eventSource.addEventListener('status', (event) => {
        const operation = JSON.parse(event.data);
        setProgress(progressForStatus(operation.status));
        setOperationStatus(
            operation.status === 'processing' ? 'Processing' : 'Queued',
            'The file is being processed.',
        );
    });

    eventSource.addEventListener('completed', (event) => {
        const operation = JSON.parse(event.data);
        showCompletedOperation(operation);
        eventSource.close();
    });

    eventSource.addEventListener('failed', (event) => {
        const operation = JSON.parse(event.data);
        showFailedOperation(operation);
        eventSource.close();
    });

    eventSource.addEventListener('heartbeat', () => {
        setOperationStatus(statusLabel.textContent, 'The file is still being processed.');
    });

    eventSource.onerror = () => {
        if (eventSource.readyState !== EventSource.CLOSED) {
            setOperationStatus(statusLabel.textContent, 'Reconnecting to the status stream.');

            return;
        }

        setProgressLoading(false);
        showOperationError('The status connection was lost.');
        submitButton.disabled = false;
    };
}

function handleValidationErrors(response) {
    const errors = response.errors ?? {};
    const messages = Object.values(errors).flat();

    setProgressLoading(false);
    showOperationError(messages.length > 0 ? messages.join(' ') : 'The file operation request was invalid.');
    submitButton.disabled = false;
}

function submitForm(event) {
    event.preventDefault();

    const selectedFile = fileInput.files?.[0];

    if (!selectedFile || !validateSelectedFile() || !validateOutputName()) {
        return;
    }

    clearOperationError();
    statusDialog.showModal();
    setDownloadAvailability(false);
    downloadLink.textContent = 'Download result';
    downloadLink.classList.remove('hidden');
    submitButton.disabled = true;
    setProgress(0);
    setProgressLoading(true);
    setOperationStatus('Uploading', 'Uploading the selected file.');

    const formData = new FormData(form);
    const request = new XMLHttpRequest();

    request.open('POST', form.action);
    request.setRequestHeader('Accept', 'application/json');
    request.setRequestHeader('X-Requested-With', 'XMLHttpRequest');

    request.upload.addEventListener('progress', (progressEvent) => {
        if (!progressEvent.lengthComputable) {
            return;
        }

        const uploadProgress = (progressEvent.loaded / progressEvent.total) * 50;
        setProgress(Math.round(uploadProgress));
    });

    request.addEventListener('load', () => {
        let response = {};

        try {
            response = JSON.parse(request.responseText);
        } catch {
            response = {};
        }

        if (request.status >= 200 && request.status < 300) {
            const operation = response.data ?? response;
            setProgress(50);
            setOperationStatus('Queued', 'The file was uploaded and queued for processing.');
            subscribeToOperation(operation.id);

            return;
        }

        handleValidationErrors(response);
    });

    request.addEventListener('error', () => {
        setProgressLoading(false);
        showOperationError('The file could not be uploaded.');
        submitButton.disabled = false;
    });

    request.send(formData);
}

fileInput.addEventListener('change', () => {
    updateFileDetails();
    validateSelectedFile();
    updateOutputName();
});

operationInputs.forEach((input) => {
    input.addEventListener('change', () => {
        updateOutputName();
        clearOutputNameError();
    });
});

outputNameInput.addEventListener('input', () => {
    updateSubmitState();
    clearOutputNameError();
});
outputNameInput.addEventListener('blur', validateOutputName);
statusDialog.addEventListener('close', () => {
    setProgress(0);
    setProgressLoading(false);
});
statusDialogCloseButton.addEventListener('click', closeOperationStatus);
async function saveDownloadWithPicker() {
    let fileHandle;

    try {
        fileHandle = await window.showSaveFilePicker({ suggestedName: downloadLink.dataset.outputName });
    } catch (error) {
        if (error.name !== 'AbortError') {
            window.location.assign(downloadLink.href);
        }

        return;
    }

    try {
        clearOperationError();
        setOperationStatus('Saving', `Saving ${fileHandle.name} to the chosen location.`);

        const response = await fetch(downloadLink.href);

        if (!response.ok) {
            throw new Error(`Download failed with status ${response.status}.`);
        }

        await response.body.pipeTo(await fileHandle.createWritable());
        setOperationStatus('Saved', `Saved as ${fileHandle.name} in the folder you chose.`);
    } catch {
        showOperationError('The file could not be saved.');
    }
}

downloadLink.addEventListener('click', (event) => {
    if (downloadLink.getAttribute('aria-disabled') === 'true') {
        event.preventDefault();

        return;
    }

    if (!('showSaveFilePicker' in window)) {
        closeOperationStatus();

        return;
    }

    event.preventDefault();
    saveDownloadWithPicker();
});
form.addEventListener('submit', submitForm);
