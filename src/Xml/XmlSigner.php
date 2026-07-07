<?php

declare(strict_types=1);

namespace Rumbleh\Nfse\Xml;

use Rumbleh\Nfse\Certificate\Certificate;
use Rumbleh\Nfse\Exceptions\NfseException;

/**
 * Assinatura XMLDSig enveloped no padrão do Sistema Nacional NFS-e
 * (Manual de Integração v1.01, seção 7.3.3).
 *
 * Assina o elemento infDPS (na DPS) ou infPedReg (nos eventos), referenciado
 * pelo atributo Id, com o bloco Signature inserido como irmão do elemento
 * assinado, dentro do elemento raiz.
 *
 * Algoritmos:
 *  - default 'sha1': rsa-sha1 + sha1 + C14N 20010315 — o único conjunto
 *    especificado no manual oficial e comprovado em produção;
 *  - 'sha256': rsa-sha256 + sha256 — aceito pelo XSD v1.01 (schema xmldsig
 *    irrestrito), útil onde a distro bloqueia assinatura SHA-1 (RHEL/Fedora).
 *
 * IMPORTANTE: o XML assinado não pode ser re-serializado/alterado depois —
 * qualquer mudança de bytes invalida o digest e gera a rejeição E0714.
 */
final class XmlSigner
{
    private const DSIG_NS = 'http://www.w3.org/2000/09/xmldsig#';

    private const C14N_URI = 'http://www.w3.org/TR/2001/REC-xml-c14n-20010315';

    private const ENVELOPED_URI = 'http://www.w3.org/2000/09/xmldsig#enveloped-signature';

    private const ALGOS = [
        'sha1' => [
            'signature' => 'http://www.w3.org/2000/09/xmldsig#rsa-sha1',
            'digest' => 'http://www.w3.org/2000/09/xmldsig#sha1',
            'openssl' => OPENSSL_ALGO_SHA1,
            'hash' => 'sha1',
        ],
        'sha256' => [
            'signature' => 'http://www.w3.org/2001/04/xmldsig-more#rsa-sha256',
            'digest' => 'http://www.w3.org/2001/04/xmlenc#sha256',
            'openssl' => OPENSSL_ALGO_SHA256,
            'hash' => 'sha256',
        ],
    ];

    public function __construct(
        private readonly Certificate $certificate,
        private readonly string $algorithm = 'sha1',
    ) {
        if (!isset(self::ALGOS[$this->algorithm])) {
            throw new NfseException("Algoritmo de assinatura inválido: '{$this->algorithm}'. Use 'sha1' ou 'sha256'.");
        }
    }

    /**
     * Assina o documento in place e retorna o XML assinado como string.
     *
     * @param \DOMDocument $doc     Documento contendo o elemento a assinar
     * @param string       $tagName Nome do elemento assinado ('infDPS' ou 'infPedReg')
     */
    public function sign(\DOMDocument $doc, string $tagName): string
    {
        $algo = self::ALGOS[$this->algorithm];

        $nodes = $doc->getElementsByTagName($tagName);
        if ($nodes->length === 0) {
            throw new NfseException("Elemento <{$tagName}> não encontrado no XML para assinatura.");
        }
        /** @var \DOMElement $node */
        $node = $nodes->item(0);

        $id = $node->getAttribute('Id');
        if ($id === '') {
            throw new NfseException("Elemento <{$tagName}> sem atributo Id — não é possível referenciar a assinatura.");
        }
        // Necessário para Reference URI="#id" resolver em validações locais.
        $node->setIdAttribute('Id', true);

        // 1. Digest do elemento assinado, canonicalizado (C14N).
        $canonical = $node->C14N(true, false, null, null);
        if ($canonical === false || $canonical === '') {
            throw new NfseException('Falha ao canonicalizar o elemento para assinatura.');
        }
        $digestValue = base64_encode(hash($algo['hash'], $canonical, true));

        // 2. Monta o SignedInfo.
        $signature = $doc->createElementNS(self::DSIG_NS, 'Signature');
        $node->parentNode->appendChild($signature);

        $signedInfo = $doc->createElementNS(self::DSIG_NS, 'SignedInfo');
        $signature->appendChild($signedInfo);

        $c14nMethod = $doc->createElementNS(self::DSIG_NS, 'CanonicalizationMethod');
        $c14nMethod->setAttribute('Algorithm', self::C14N_URI);
        $signedInfo->appendChild($c14nMethod);

        $sigMethod = $doc->createElementNS(self::DSIG_NS, 'SignatureMethod');
        $sigMethod->setAttribute('Algorithm', $algo['signature']);
        $signedInfo->appendChild($sigMethod);

        $reference = $doc->createElementNS(self::DSIG_NS, 'Reference');
        $reference->setAttribute('URI', '#' . $id);
        $signedInfo->appendChild($reference);

        $transforms = $doc->createElementNS(self::DSIG_NS, 'Transforms');
        $reference->appendChild($transforms);

        $transform1 = $doc->createElementNS(self::DSIG_NS, 'Transform');
        $transform1->setAttribute('Algorithm', self::ENVELOPED_URI);
        $transforms->appendChild($transform1);

        $transform2 = $doc->createElementNS(self::DSIG_NS, 'Transform');
        $transform2->setAttribute('Algorithm', self::C14N_URI);
        $transforms->appendChild($transform2);

        $digestMethod = $doc->createElementNS(self::DSIG_NS, 'DigestMethod');
        $digestMethod->setAttribute('Algorithm', $algo['digest']);
        $reference->appendChild($digestMethod);

        $digestValueEl = $doc->createElementNS(self::DSIG_NS, 'DigestValue');
        $digestValueEl->appendChild($doc->createTextNode($digestValue));
        $reference->appendChild($digestValueEl);

        // 3. Assina o SignedInfo canonicalizado.
        $signedInfoC14n = $signedInfo->C14N(true, false, null, null);
        $this->certificate->assertUsable();

        $privateKey = openssl_pkey_get_private($this->certificate->privateKeyPem());
        if ($privateKey === false) {
            throw new NfseException('Não foi possível carregar a chave privada para assinatura: ' . (openssl_error_string() ?: 'sem detalhe'));
        }

        $signatureValue = '';
        if (!openssl_sign($signedInfoC14n, $signatureValue, $privateKey, $algo['openssl'])) {
            $detalhe = openssl_error_string() ?: 'sem detalhe';
            $dica = str_contains($detalhe, 'invalid digest')
                ? ' Sua distribuição parece bloquear assinaturas SHA-1 (crypto-policies do RHEL/Fedora); configure nfse.assinatura.algoritmo = sha256 ou libere SHA-1 na política.'
                : '';
            throw new NfseException("Falha ao assinar (openssl_sign): {$detalhe}.{$dica}");
        }

        $sigValueEl = $doc->createElementNS(self::DSIG_NS, 'SignatureValue');
        $sigValueEl->appendChild($doc->createTextNode(base64_encode($signatureValue)));
        $signature->appendChild($sigValueEl);

        // 4. KeyInfo apenas com o X509Certificate (o manual proíbe
        //    X509SubjectName, X509IssuerSerial, KeyValue etc.).
        $keyInfo = $doc->createElementNS(self::DSIG_NS, 'KeyInfo');
        $signature->appendChild($keyInfo);

        $x509Data = $doc->createElementNS(self::DSIG_NS, 'X509Data');
        $keyInfo->appendChild($x509Data);

        $x509Cert = $doc->createElementNS(self::DSIG_NS, 'X509Certificate');
        $x509Cert->appendChild($doc->createTextNode($this->certificate->certBase64()));
        $x509Data->appendChild($x509Cert);

        return $doc->saveXML();
    }

    /**
     * Verificação local da assinatura (diagnóstico — não substitui a validação
     * do SEFIN). Confere o DigestValue e o SignatureValue.
     */
    public function verify(string $signedXml, string $tagName): bool
    {
        $doc = new \DOMDocument();
        $doc->preserveWhiteSpace = true;

        libxml_use_internal_errors(true);
        $carregou = $doc->loadXML($signedXml);
        libxml_clear_errors();
        libxml_use_internal_errors(false);
        if (!$carregou) {
            return false;
        }

        $node = $doc->getElementsByTagName($tagName)->item(0);
        if (!$node instanceof \DOMElement) {
            return false;
        }
        $id = $node->getAttribute('Id');

        // Seleciona a Signature cuja Reference aponta para o elemento-alvo
        // (o XML da NFS-e retornado pelo SEFIN contém mais de uma assinatura:
        // a da DPS encapsulada e a da própria NFS-e).
        $signature = null;
        foreach ($doc->getElementsByTagNameNS(self::DSIG_NS, 'Signature') as $candidata) {
            $ref = $candidata->getElementsByTagNameNS(self::DSIG_NS, 'Reference')->item(0);
            if ($ref instanceof \DOMElement && $ref->getAttribute('URI') === '#' . $id) {
                $signature = $candidata;
                break;
            }
        }
        if ($signature === null) {
            return false;
        }

        $digestMethod = $signature->getElementsByTagNameNS(self::DSIG_NS, 'DigestMethod')->item(0);
        $sigMethod = $signature->getElementsByTagNameNS(self::DSIG_NS, 'SignatureMethod')->item(0);
        $digestValue = $signature->getElementsByTagNameNS(self::DSIG_NS, 'DigestValue')->item(0);
        $sigValue = $signature->getElementsByTagNameNS(self::DSIG_NS, 'SignatureValue')->item(0);
        $signedInfo = $signature->getElementsByTagNameNS(self::DSIG_NS, 'SignedInfo')->item(0);
        $x509 = $signature->getElementsByTagNameNS(self::DSIG_NS, 'X509Certificate')->item(0);
        if (!$digestMethod || !$sigMethod || !$digestValue || !$sigValue || !$signedInfo || !$x509) {
            return false;
        }

        $hash = str_contains($digestMethod->getAttribute('Algorithm'), 'sha256') ? 'sha256' : 'sha1';
        $opensslAlgo = str_contains($sigMethod->getAttribute('Algorithm'), 'sha256')
            ? OPENSSL_ALGO_SHA256
            : OPENSSL_ALGO_SHA1;

        // O digest é computado sobre o elemento SEM a assinatura verificada
        // (enveloped) — remove no clone apenas a Signature correspondente.
        $clone = new \DOMDocument();
        $clone->preserveWhiteSpace = true;
        $clone->loadXML($signedXml);
        $cloneNode = $clone->getElementsByTagName($tagName)->item(0);
        if (!$cloneNode instanceof \DOMElement) {
            return false;
        }
        foreach ($clone->getElementsByTagNameNS(self::DSIG_NS, 'Signature') as $cloneSig) {
            $ref = $cloneSig->getElementsByTagNameNS(self::DSIG_NS, 'Reference')->item(0);
            if ($ref instanceof \DOMElement && $ref->getAttribute('URI') === '#' . $id) {
                $cloneSig->parentNode->removeChild($cloneSig);
                break;
            }
        }

        $expectedDigest = base64_encode(hash($hash, $cloneNode->C14N(true, false, null, null), true));
        if (!hash_equals($expectedDigest, trim($digestValue->textContent))) {
            return false;
        }

        $certPem = "-----BEGIN CERTIFICATE-----\n"
            . chunk_split(preg_replace('/\s+/', '', $x509->textContent), 64, "\n")
            . "-----END CERTIFICATE-----\n";
        $publicKey = openssl_pkey_get_public($certPem);
        if ($publicKey === false) {
            return false;
        }

        return openssl_verify(
            $signedInfo->C14N(true, false, null, null),
            base64_decode(trim($sigValue->textContent)),
            $publicKey,
            $opensslAlgo,
        ) === 1;
    }
}
