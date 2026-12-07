export const emptyAddress = () => ({ logradouro: '', numero: '', complemento: '', bairro: '', cidade: '', uf: '', cep: '', latitude: '', longitude: '' });
export const addressText = (address) => address ? [address.logradouro, address.numero, address.complemento, address.bairro, address.cidade, address.uf, address.cep].filter(Boolean).join(', ') : 'Endereço não informado';
export const addressPoint = (address) => {
    if (address?.latitude === '' || address?.longitude === '' || address?.latitude == null || address?.longitude == null) return null;
    const lat = Number(address.latitude), lng = Number(address.longitude);
    return Number.isFinite(lat) && Number.isFinite(lng) && Math.abs(lat) <= 90 && Math.abs(lng) <= 180 ? [lat, lng] : null;
};
export const addressPairKey = (origin, destination) => JSON.stringify([origin, destination]);
