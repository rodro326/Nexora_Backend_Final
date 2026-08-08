@extends('adminlte::page')

@section('title', 'Add Category')

@section('content_header')
    <h1>Add New Category</h1>
@stop

@section('content')

<div class="card">

    <div class="card-header">
        <h3 class="card-title">Create Category</h3>
    </div>

    <form action="{{ route('categories.store') }}" method="POST">

        @csrf

        <div class="card-body">

            <div class="form-group">
                <label>Category Name</label>

                <input type="text"
                       name="name"
                       class="form-control"
                       placeholder="Enter Category Name"
                       value="{{ old('name') }}">

                @error('name')
                    <small class="text-danger">{{ $message }}</small>
                @enderror
            </div>

            <div class="form-group mt-3">
                <label>Description</label>

                <textarea name="description"
                          rows="4"
                          class="form-control">{{ old('description') }}</textarea>
            </div>

            <div class="form-group mt-3">
                <label>Status</label>

                <select name="status" class="form-control">
                    <option value="1">Active</option>
                    <option value="0">Inactive</option>
                </select>
            </div>

        </div>

        <div class="card-footer">

            <button type="submit" class="btn btn-primary">
                Save Category
            </button>

            <a href="{{ route('categories.index') }}" class="btn btn-secondary">
                Cancel
            </a>

        </div>

    </form>

</div>

@stop