<div>
  <button wire:click='remove()' class='text-red-500 flex items-center cursor-pointer'>
    Delete
    <div wire:loading
      class="animate-spin inline-block size-4 border-3 border-current border-t-transparent text-red-500 rounded-full dark:text-red-500"
      role="status" aria-label="loading">
      <span class="sr-only">Loading...</span>
    </div>
  </button>
</div>
