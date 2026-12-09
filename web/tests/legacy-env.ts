/**
 * Maps the retired NFT_* variables onto their STOREFRONT_* names, so a shop or CI job that still
 * exports the old ones keeps working. A STOREFRONT_* value always wins.
 */
for (const [key, value] of Object.entries(process.env)) {
  if (key.startsWith('NFT_') && value !== undefined) {
    process.env[`STOREFRONT_${key.slice(4)}`] ??= value;
  }
}

export {};
