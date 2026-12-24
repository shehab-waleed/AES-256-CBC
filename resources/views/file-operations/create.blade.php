@extends('layouts.app')

@section('content')
    <section class="space-y-8">
        <header class="space-y-2">
            <h1 class="text-3xl font-semibold tracking-tight text-slate-900">
                Secure file encryption
            </h1>
            <p class="text-slate-600">
                Encrypt and decrypt local files using AES-256-CBC.
            </p>
        </header>

        <form
            id="file-operation-form"
            class="space-y-8 rounded-2xl bg-white p-8 shadow-sm ring-1 ring-slate-200"
            action="{{ route('file-operations.store') }}"
            enctype="multipart/form-data"
            method="post"
        >
            <div class="space-y-2">
                <label class="block text-sm font-medium text-slate-700" for="file">
                    File
                </label>
                <input
                    aria-describedby="file-error"
                    class="block w-full cursor-pointer rounded-lg border border-slate-300 bg-white p-3 text-sm text-slate-600 file:cursor-pointer file:mr-4 file:rounded-md file:border-0 file:bg-slate-900 file:px-4 file:py-2 file:text-sm file:font-medium file:text-white hover:file:bg-slate-700"
                    data-max-upload-bytes="{{ config('file-cipher.max_upload_kilobytes') * 1024 }}"
                    id="file"
                    name="file"
                    type="file"
                >
                <p class="hidden text-sm text-red-600" id="file-error" role="alert"></p>
            </div>

            <dl id="file-details" class="hidden grid gap-4 rounded-xl bg-slate-50 p-4 sm:grid-cols-3">
                <div class="space-y-1">
                    <dt class="text-xs font-medium uppercase tracking-wide text-slate-500">
                        Name
                    </dt>
                    <dd id="file-name" class="truncate text-sm font-medium text-slate-900"></dd>
                </div>
                <div class="space-y-1">
                    <dt class="text-xs font-medium uppercase tracking-wide text-slate-500">
                        Size
                    </dt>
                    <dd id="file-size" class="text-sm font-medium text-slate-900"></dd>
                </div>
                <div class="space-y-1">
                    <dt class="text-xs font-medium uppercase tracking-wide text-slate-500">
                        Extension
                    </dt>
                    <dd id="file-extension" class="text-sm font-medium text-slate-900"></dd>
                </div>
            </dl>

            <fieldset class="space-y-4">
                <legend class="text-sm font-medium text-slate-700">
                    Operation
                </legend>

                <div class="grid gap-3 sm:grid-cols-2">
                    <label class="flex cursor-pointer items-center gap-3 rounded-xl border border-slate-200 p-4 has-[:checked]:border-slate-900 has-[:checked]:bg-slate-900 has-[:checked]:text-white">
                        <input class="h-4 w-4 border-slate-300 text-slate-900" id="operation-encrypt" name="operation" type="radio" value="encrypt" checked>
                        <span class="text-sm font-medium">Encrypt</span>
                    </label>

                    <label class="flex cursor-pointer items-center gap-3 rounded-xl border border-slate-200 p-4 has-[:checked]:border-slate-900 has-[:checked]:bg-slate-900 has-[:checked]:text-white">
                        <input class="h-4 w-4 border-slate-300 text-slate-900" id="operation-decrypt" name="operation" type="radio" value="decrypt">
                        <span class="text-sm font-medium">Decrypt</span>
                    </label>
                </div>
            </fieldset>

            <div class="space-y-2">
                <label class="block text-sm font-medium text-slate-700" for="output-name">
                    Output file name
                </label>
                <input
                    aria-describedby="output-name-error"
                    class="block w-full rounded-lg border border-slate-300 p-3 text-sm shadow-sm outline-none focus:border-slate-900 focus:ring-2 focus:ring-slate-900/10"
                    data-max-length="{{ config('file-operations.output_name_max_length') }}"
                    id="output-name"
                    maxlength="{{ config('file-operations.output_name_max_length') }}"
                    name="output_name"
                    type="text"
                    placeholder="Choose the downloaded file name"
                >
                <p class="hidden text-sm text-red-600" id="output-name-error" role="alert"></p>
            </div>

            <button
                class="inline-flex w-full cursor-pointer items-center justify-center rounded-xl bg-slate-900 px-5 py-3 text-sm font-semibold text-white transition hover:bg-slate-700 disabled:cursor-not-allowed disabled:opacity-50"
                disabled
                id="submit-button"
                type="submit"
            >
                Start operation
            </button>
        </form>

        <dialog
            aria-labelledby="operation-status-title"
            class="m-auto w-[calc(100vw-2rem)] max-w-md rounded-2xl bg-white p-0 shadow-xl ring-1 ring-slate-200"
            id="operation-status"
        >
            <section class="space-y-4 p-6">
                <header class="flex items-start justify-between gap-4">
                    <div class="space-y-1">
                        <h2 class="text-lg font-semibold text-slate-900" id="operation-status-title">
                            Operation status
                        </h2>
                        <span class="text-xs font-medium uppercase tracking-wide text-slate-500" id="operation-status-label">
                            Queued
                        </span>
                    </div>

                    <button
                        aria-label="Close operation status"
                        class="cursor-pointer rounded-lg p-2 text-slate-500 transition hover:bg-slate-100 hover:text-slate-900"
                        id="operation-status-close"
                        type="button"
                    >
                        <span aria-hidden="true">&times;</span>
                    </button>
                </header>

                <div class="h-2 overflow-hidden rounded-full bg-slate-100 shadow-inner">
                    <div
                        aria-label="File operation progress"
                        aria-valuemax="100"
                        aria-valuemin="0"
                        aria-valuenow="0"
                        class="h-full w-0 rounded-full bg-gradient-to-r from-slate-900 via-slate-800 to-slate-700 transition-all duration-500 ease-out"
                        id="upload-progress-bar"
                        role="progressbar"
                    ></div>
                </div>

                <p aria-live="polite" class="text-sm text-slate-600" id="operation-status-message">
                    Uploading the selected file.
                </p>

                <div class="hidden rounded-xl bg-red-50 p-4 text-sm text-red-700" id="operation-error" role="alert"></div>

                <a
                    class="hidden inline-flex cursor-not-allowed items-center justify-center rounded-xl bg-slate-900 px-5 py-3 text-sm font-semibold text-white opacity-50 transition hover:bg-slate-700"
                    id="download-link"
                    rel="noopener"
                >
                    Download result
                </a>
            </section>
        </dialog>
    </section>
@endsection
